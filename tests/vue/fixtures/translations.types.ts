import { useTranslator } from "#liaison/translations";

import { createTrans } from "./translator.js";
import { useTranslator as validatorsOnly } from "./validators/translations.js";

// @ts-expect-error There is no default domain when only validators are exported.
validatorsOnly();

validatorsOnly("validators").trans("ui.validator", { "%count%": 2 });

const { trans } = useTranslator();
const { trans: validators } = useTranslator("validators");

trans("ui.save");

trans("ui.save", {});

trans("ui.save", undefined);

trans("ui.greeting", { "%name%": "Ada" });

trans("ui.brace", { "{{ name }}": "Ada" });

trans("ui.project_count", { count: 2 });

trans("ui.number", { amount: 2.5 });

trans("ui.date", { at: new Date() });

trans("ui.time", { at: new Date() });

trans("ui.select", { gender: "anything-else" });

trans("ui.nested", { gender: "other", name: "Ada", count: 2 });

trans("ui.repeated", { count: 2 });

trans("ui.shared", { "%name%": "Ada" });

validators("ui.shared", { "%count%": 2 });

validators("ui.mixed");

validators("ui.validator", { "%count%": 2 });

// Structural variables/spreads with extra properties intentionally remain valid.
const extra = { "%name%": "Ada", extra: "allowed structurally" };

trans("ui.greeting", extra);

trans("ui.greeting", { ...extra });

// @ts-expect-error Required parameters cannot be omitted.
trans("ui.greeting");

// @ts-expect-error Required parameters cannot be undefined.
trans("ui.greeting", undefined);

// @ts-expect-error Required parameters cannot be empty.
trans("ui.greeting", {});

// @ts-expect-error Classic spelling is preserved, including percent signs.
trans("ui.greeting", { name: "Ada" });

// @ts-expect-error Wrong parameter primitive.
trans("ui.greeting", { "%name%": 2 });

// @ts-expect-error Fresh excess properties are rejected.
trans("ui.greeting", { "%name%": "Ada", extra: "x" });

// @ts-expect-error No-parameter messages reject fresh extras.
trans("ui.save", { extra: "x" });

// @ts-expect-error No-parameter messages also reject variables with extras.
trans("ui.save", extra);

// @ts-expect-error Unknown ID.
trans("ui.unknown");

// @ts-expect-error Validators-only key is not in the default messages domain.
trans("ui.validator", { "%count%": 2 });

// @ts-expect-error Collision cannot infer another domain from the parameters.
trans("ui.shared", { "%count%": 2 });

// @ts-expect-error No-param alternate domain must not make messages optional.
trans("ui.mixed");

// @ts-expect-error Bound validator domain cannot accept messages parameters.
validators("ui.shared", { "%name%": "Ada" });

// @ts-expect-error Bound validator domain still requires its parameters.
validators("ui.shared");

// @ts-expect-error Classic count is numeric.
validators("ui.validator", { "%count%": "2" });

// @ts-expect-error ICU plural is numeric.
trans("ui.project_count", { count: "2" });

// @ts-expect-error Repeated unformatted ICU occurrence does not erase number type.
trans("ui.repeated", { count: "2" });

// @ts-expect-error ICU number is numeric.
trans("ui.number", { amount: "2" });

// @ts-expect-error ICU dates require Date, not strings.
trans("ui.date", { at: "2026-12-24" });

// @ts-expect-error ICU time requires Date, not a timestamp.
trans("ui.time", { at: 123 });

// @ts-expect-error ICU select is any string, not a number.
trans("ui.select", { gender: 1 });

// @ts-expect-error Nested branch parameters are collectively required.
trans("ui.nested", { gender: "other", name: "Ada" });

// @ts-expect-error Domain cannot be changed on a call.
trans("ui.save", {}, "validators");

// @ts-expect-error Locale cannot be changed on a call.
trans("ui.save", {}, "messages", "fr");

// @ts-expect-error Domain is public, not the ICU storage domain.
useTranslator("messages+intl-icu");

// @ts-expect-error Unexported domain.
useTranslator("private");

declare const unionKey: "ui.save" | "ui.greeting";

// @ts-expect-error A union key must be narrowed even if some keys have no params.
trans(unionKey);

// @ts-expect-error Passing one branch's params does not correlate a union key.
trans(unionKey, { "%name%": "Ada" });

declare const requiredUnion: "ui.greeting" | "ui.project_count";

// @ts-expect-error Two required schemas also require key narrowing.
trans(requiredUnion, { "%name%": "Ada" });

// @ts-expect-error Combining both objects still does not narrow the key.
trans(requiredUnion, { "%name%": "Ada", count: 2 });

declare const domain: "messages" | "validators";

// @ts-expect-error Union domains must be narrowed before binding.
useTranslator(domain);

if (domain === "messages") {
  useTranslator(domain).trans("ui.greeting", { "%name%": "Ada" });
}

if (unionKey === "ui.greeting") {
  trans(unionKey, { "%name%": "Ada" });
}

const factory = async () => {
  const direct = await createTrans("fr_CA");
  direct("ui.greeting", { "%name%": "Ada" });
  direct.inDomain("validators")("ui.shared", { "%count%": 2 });
  // @ts-expect-error Factory's direct callable is also bound to messages.
  direct("ui.shared", { "%count%": 2 });
  // @ts-expect-error Factory cannot bind union domains either.
  direct.inDomain(domain);
  // @ts-expect-error Factory cannot bind private domains.
  direct.inDomain("private");
};

void factory;
