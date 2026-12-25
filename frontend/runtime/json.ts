/* oxlint-disable anti-slop/no-unknown-parameters, anti-slop/no-runtime-typeof -- This module is the JSON transport parsing boundary. */
import {
  http,
  HttpCancelledError,
  HttpNetworkError,
  HttpResponseError,
} from "@inertiajs/core";
import type {
  FormDataErrors,
  HttpRequestConfig,
  HttpResponse,
  Method,
} from "@inertiajs/core";

import type {
  Endpoint,
  MutationEndpoint,
  Narrow,
  QueryEndpoint,
  RequestOf,
  Target,
  Wire,
} from "./endpoint.js";

// Inertia skips indexed keys on optional arrays. Errors describe submitted rows,
// so traverse their non-null shape without changing the editable payload type.
type ErrorFields<T> = T extends Blob | Date
  ? T
  : T extends object
    ? { [K in keyof T]-?: ErrorFields<NonNullable<T[K]>> }
    : T;

export type Validation<T> = Partial<
  FormDataErrors<ErrorFields<NonNullable<T>>>
> & {
  _form?: string;
};

export class RequestError<Input = unknown> extends Error {
  readonly category:
    | "http"
    | "network"
    | "protocol"
    | "validation"
    | "cancelled";
  readonly status: number | null;
  readonly errors: Validation<Input>;
  readonly route?: string;
  readonly headers: Pick<Headers, "get">;

  constructor(
    category: RequestError["category"],
    status: number | null = null,
    errors: Validation<Input> = {},
    route?: string,
    headers?: HttpResponse["headers"]
  ) {
    super(`Liaison request failed: ${category}${status ? ` (${status})` : ""}`);
    this.name = "RequestError";
    this.category = category;
    this.status = status;
    this.errors = errors;
    this.route = route;
    this.headers = responseHeaders(headers);
  }
}

export const isValidationError = <E extends QueryEndpoint | MutationEndpoint>(
  error: unknown,
  target: Target<E>
): error is RequestError<RequestOf<Target<E>>> =>
  error instanceof RequestError &&
  error.category === "validation" &&
  error.route === target.endpoint.name;

const validation = (value: unknown): Record<string, string> | undefined => {
  if (!value || typeof value !== "object" || !("errors" in value)) {
    return;
  }

  const { errors } = value;

  if (!errors || typeof errors !== "object" || Array.isArray(errors)) {
    return;
  }

  const result: Record<string, string> = {};

  for (const [field, messages] of Object.entries(errors)) {
    if (
      !Array.isArray(messages) ||
      !messages.length ||
      !messages.every((message) => typeof message === "string")
    ) {
      return;
    }

    const [first] = messages;
    result[field] = first;
  }

  return Object.keys(result).length ? result : undefined;
};

export const responseHeaders = (values?: HttpResponse["headers"]) => {
  const headers = new Headers(values);

  return { get: (name: string) => headers.get(name) };
};

export const assertOrigin = (url: string) => {
  if (
    typeof window === "undefined" ||
    new URL(url, document.baseURI).origin !== window.location.origin
  ) {
    throw new RequestError("protocol");
  }
};

/** File parts stay separate from the JSON object, even with no selected files. */
export const encodeBody = (endpoint: Endpoint, body: unknown) => {
  if (!endpoint.uploads) {
    return body;
  }

  if (!body || typeof body !== "object" || Array.isArray(body)) {
    throw new TypeError("Expected an upload object.");
  }

  const data = new FormData();
  const fields = new Map(Object.entries(body));

  for (const [name, multiple] of Object.entries(endpoint.uploads)) {
    const value = fields.get(name);
    fields.delete(name);

    if (value === undefined || (!multiple && value === null)) {
      continue;
    }

    if (multiple !== Array.isArray(value)) {
      throw new TypeError(`Unexpected upload cardinality for ${name}.`);
    }

    const files = Array.isArray(value) ? value : [value];

    for (const [index, file] of files.entries()) {
      if (!(file instanceof File)) {
        throw new TypeError(`Expected a File for ${name}.`);
      }

      data.append(multiple ? `${name}[${index}]` : name, file);
    }
  }

  if (endpoint.filesOnly) {
    if (fields.size) {
      throw new TypeError("Unexpected fields on a files-only request.");
    }
  } else {
    data.append("_payload", JSON.stringify(Object.fromEntries(fields)));
  }

  return data;
};

const normalize = <T>(response: HttpResponse, route: string): T => {
  if (response.status === 204) {
    // SAFETY: Symfony answers void and null results with 204. Both have the generated type null.
    return null as T;
  }

  let value: unknown;

  try {
    value = JSON.parse(response.data);
  } catch {
    throw new RequestError(
      response.status >= 300 ? "http" : "protocol",
      response.status,
      {},
      route,
      response.headers
    );
  }

  if (response.status === 422) {
    const errors = validation(value);

    if (errors) {
      throw new RequestError(
        "validation",
        422,
        errors,
        route,
        response.headers
      );
    }
  }

  if (response.status < 200 || response.status >= 300) {
    throw new RequestError(
      "http",
      response.status,
      {},
      route,
      response.headers
    );
  }

  // SAFETY: Successful JSON follows the generated server return contract. No runtime DTO schema is generated.
  return value as T;
};

/** Normalize only transport failures; unexpected application errors still reject. */
export const executeJson = async <E extends Endpoint & { method: Method }>(
  target: Target<E>,
  body: unknown,
  signal?: AbortSignal,
  onUploadProgress?: HttpRequestConfig["onUploadProgress"]
): Promise<Wire<E>["result"]> => {
  assertOrigin(target.url);

  if (signal?.aborted) {
    throw new RequestError("cancelled");
  }

  const data = encodeBody(target.endpoint, body);
  let response: HttpResponse;

  try {
    response = await http.getClient().request({
      method: target.method,
      url: target.url,
      data,
      onUploadProgress,
      signal,
      headers:
        data === undefined || data instanceof FormData
          ? { Accept: "application/json" }
          : { Accept: "application/json", "Content-Type": "application/json" },
    });
  } catch (error) {
    if (error instanceof HttpCancelledError || signal?.aborted) {
      throw new RequestError("cancelled");
    }

    if (error instanceof HttpResponseError) {
      ({ response } = error);
    } else if (error instanceof HttpNetworkError) {
      throw new RequestError("network");
    } else {
      throw error;
    }
  }

  if (signal?.aborted) {
    throw new RequestError("cancelled");
  }

  return normalize<Wire<E>["result"]>(response, target.endpoint.name);
};

export function request<E extends QueryEndpoint>(
  target: Target<E>,
  options?: { signal?: AbortSignal }
): Promise<Wire<E>["result"]>;
export function request<E extends MutationEndpoint>(
  target: Target<E> & Narrow<E>,
  ...args: [Wire<NoInfer<E>>["body"]] extends [undefined]
    ? []
    : [body: Wire<NoInfer<E>>["body"]]
): Promise<Wire<E>["result"]>;
export function request(
  target: Target<QueryEndpoint | MutationEndpoint>,
  input?: unknown
) {
  if (target.method === "get") {
    // SAFETY: The GET overload accepts only request options.
    return executeJson(
      target,
      undefined,
      (input as { signal?: AbortSignal } | undefined)?.signal
    );
  }

  return executeJson(target, input);
}
