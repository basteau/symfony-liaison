{ pkgs, ... }:

{
  packages = [
    pkgs.php85
    pkgs.php85Packages.composer
    pkgs.nodejs_24
    pkgs.pnpm
    pkgs.git
  ];

  processes = {
    symfony.exec = "pnpm run serve";
    vite.exec = "pnpm run dev";
  };
}
