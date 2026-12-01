set dotenv-load := true

export COREPACK_ENABLE_DOWNLOAD_PROMPT := "0"

default:
  @just --list

# Install locked dependencies and compile the theme and editor bundles.
bootstrap:
  composer install --no-interaction --prefer-dist
  corepack yarn install --immutable
  corepack yarn build
  local/prepare-runtime.sh

# Start WordPress and follow its logs until Ctrl+C.
dev-up:
  @local/up.sh

# Stop local containers and keep their volumes.
dev-down:
  @local/compose.sh down

# Follow the local WordPress and MariaDB logs.
dev-logs:
  @local/compose.sh logs -f

# Exercise WordPress and both bundles in a disposable stack.
test-local:
  @local/smoke.sh

# Check the authored styles, scripts, templates, and PHP.
lint:
  corepack yarn lint
  composer lint
