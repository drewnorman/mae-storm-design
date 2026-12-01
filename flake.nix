{
  description = "Development environment for the Mae Storm Design WordPress site";

  inputs.nixpkgs.url = "github:NixOS/nixpkgs/nixos-unstable";

  outputs =
    { nixpkgs, ... }:
    let
      forAllSystems = nixpkgs.lib.genAttrs [
        "aarch64-darwin"
        "aarch64-linux"
        "x86_64-darwin"
        "x86_64-linux"
      ];
    in
    {
      formatter = forAllSystems (system: nixpkgs.legacyPackages.${system}.nixfmt);

      devShells = forAllSystems (
        system:
        let
          pkgs = nixpkgs.legacyPackages.${system};
        in
        {
          default = pkgs.mkShell {
            packages = with pkgs; [
              nodejs_24
              corepack
              php83
              php83Packages.composer
              wp-cli
              podman
              podman-compose
              just
              git
              curl
              opentofu
            ];

            COREPACK_ENABLE_DOWNLOAD_PROMPT = "0";
          };
        }
      );
    };
}
