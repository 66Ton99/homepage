{
  description = "66ton99.org.ua — static site generators";

  inputs.nixpkgs.url = "github:NixOS/nixpkgs/nixpkgs-unstable";

  outputs =
    { self, nixpkgs }:
    let
      # The generators are pure CLI scripts, so the same shell works everywhere.
      systems = [
        "aarch64-darwin"
        "x86_64-darwin"
        "aarch64-linux"
        "x86_64-linux"
      ];
      forAllSystems = f: nixpkgs.lib.genAttrs systems (system: f nixpkgs.legacyPackages.${system});
    in
    {
      # `nix develop` gets you the exact PHP and Node that CI runs, which is
      # what keeps the committed site/ reproducible: the build check compares
      # generator output byte for byte, so the interpreter version is part of
      # the contract.
      devShells = forAllSystems (pkgs: {
        default = pkgs.mkShell {
          packages = [
            # The default php85 build already carries everything both halves
            # need: gd + freetype + mbstring for the generators, and
            # pdo_mysql + intl + mbstring + opcache for src/vehicles/. Built
            # with withExtensions instead, gd would lose freetype and
            # make_og.php would stop rendering text.
            pkgs.php85
            pkgs.php85.packages.composer # src/vehicles/ dependencies
            pkgs.nodejs_24
          ];
        };
      });
    };
}
