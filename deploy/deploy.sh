#!/usr/bin/env bash
#
# Trio Fantasticus — production deploy for a fresh Ubuntu 24.04 host (e.g. AWS EC2).
#
# Run from the project checkout on the server, as root:
#
#   sudo ./deploy/deploy.sh                      # HTTP on the instance's public address
#   sudo ./deploy/deploy.sh --domain game.example.com   # HTTPS (Let's Encrypt) for a domain
#   sudo ./deploy/deploy.sh --pull               # git pull first, then redeploy
#
# Safe to run again at any time: it installs only what is missing, keeps the existing .env
# (secrets, database password, seeded users) and only rebuilds and restarts the containers.
#
# Options:
#   --domain NAME     Serve https://NAME (DNS A record must point at this host; ports 80/443 open).
#                     Once set it is remembered in .env; later runs keep it.
#   --http            Go back to plain HTTP on the public address (forget the domain).
#   --pull            `git pull --ff-only` before deploying.
#   --skip-firewall   Do not touch ufw (e.g. when only the AWS security group is used).
#   --skip-swap       Do not create a swap file on small instances.
#   -h, --help        Show this help.

set -euo pipefail

# ----------------------------------------------------------------------------- setup
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
COMPOSE=(docker compose -f "$APP_DIR/docker-compose.prod.yml" --project-directory "$APP_DIR")
ENV_FILE="$APP_DIR/.env"

DOMAIN=""
FORCE_HTTP=0
PULL=0
SKIP_FIREWALL=0
SKIP_SWAP=0

log()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33mWARNING:\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }

usage() { sed -n '2,24p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; }

while [[ $# -gt 0 ]]; do
    case "$1" in
        --domain)        DOMAIN="${2:-}"; [[ -n "$DOMAIN" ]] || die "--domain needs a value"; shift 2 ;;
        --http)          FORCE_HTTP=1; shift ;;
        --pull)          PULL=1; shift ;;
        --skip-firewall) SKIP_FIREWALL=1; shift ;;
        --skip-swap)     SKIP_SWAP=1; shift ;;
        -h|--help)       usage; exit 0 ;;
        *)               die "Unknown option: $1 (see --help)" ;;
    esac
done

[[ $EUID -eq 0 ]] || die "Run as root: sudo $0 $*"
[[ -f "$APP_DIR/docker-compose.prod.yml" ]] || die "Run this from the project checkout (docker-compose.prod.yml not found in $APP_DIR)."
if [[ -n "$DOMAIN" && ! "$DOMAIN" =~ ^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$ ]]; then
    die "Invalid domain: $DOMAIN"
fi

if [[ -r /etc/os-release ]]; then
    # shellcheck disable=SC1091
    . /etc/os-release
    [[ "${ID:-}" == "ubuntu" ]] || warn "This script targets Ubuntu 24.04; detected ${PRETTY_NAME:-unknown}."
    [[ "${VERSION_ID:-}" == "24.04" ]] || warn "Tested on Ubuntu 24.04; detected ${PRETTY_NAME:-unknown}."
fi

export DEBIAN_FRONTEND=noninteractive

# ----------------------------------------------------------------------------- packages
install_base_packages() {
    local missing=()
    for pkg in ca-certificates curl git openssl ufw; do
        dpkg -s "$pkg" >/dev/null 2>&1 || missing+=("$pkg")
    done
    if [[ ${#missing[@]} -gt 0 ]]; then
        log "Installing packages: ${missing[*]}"
        apt-get update -qq
        apt-get install -y -qq "${missing[@]}" >/dev/null
    fi
}

install_docker() {
    if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
        log "Docker already installed ($(docker --version | cut -d, -f1))"
    else
        log "Installing Docker Engine + Compose plugin from Docker's apt repository"
        install -m 0755 -d /etc/apt/keyrings
        curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
        chmod a+r /etc/apt/keyrings/docker.asc
        # shellcheck disable=SC1091
        echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
            > /etc/apt/sources.list.d/docker.list
        apt-get update -qq
        apt-get install -y -qq docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin >/dev/null
    fi
    systemctl enable --now docker >/dev/null 2>&1 || true
    docker info >/dev/null 2>&1 || die "Docker is installed but not running (try: systemctl status docker)."
    # Let the login user run docker without sudo (takes effect at their next login).
    if [[ -n "${SUDO_USER:-}" && "$SUDO_USER" != "root" ]] && ! id -nG "$SUDO_USER" | grep -qw docker; then
        usermod -aG docker "$SUDO_USER"
    fi
}

# ----------------------------------------------------------------------------- host
ensure_swap() {
    [[ $SKIP_SWAP -eq 1 ]] && return
    local mem_mb
    mem_mb=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
    if [[ $mem_mb -lt 3000 && -z "$(swapon --show --noheadings 2>/dev/null)" ]]; then
        log "Small instance (${mem_mb} MB RAM): adding a 2 GB swap file so the image build does not run out of memory"
        if [[ ! -f /swapfile ]]; then
            fallocate -l 2G /swapfile 2>/dev/null || dd if=/dev/zero of=/swapfile bs=1M count=2048 status=none
            chmod 600 /swapfile
            mkswap /swapfile >/dev/null
        fi
        swapon /swapfile || warn "Could not enable swap (continuing)."
        grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
    fi
}

configure_firewall() {
    [[ $SKIP_FIREWALL -eq 1 ]] && return
    log "Firewall: allowing SSH, HTTP and HTTPS (ufw)"
    # The OpenSSH profile only exists when openssh-server is installed; never risk locking out SSH.
    ufw allow OpenSSH >/dev/null 2>&1 || ufw allow 22/tcp >/dev/null
    ufw allow 80/tcp >/dev/null
    ufw allow 443/tcp >/dev/null
    ufw allow 443/udp >/dev/null
    ufw --force enable >/dev/null
}

# Public address of this host: EC2 instance metadata (IMDSv2) first, then the first local IP.
public_address() {
    local token addr=""
    token=$(curl -fsS -m 2 -X PUT http://169.254.169.254/latest/api/token \
        -H 'X-aws-ec2-metadata-token-ttl-seconds: 60' 2>/dev/null || true)
    if [[ -n "$token" ]]; then
        addr=$(curl -fsS -m 2 -H "X-aws-ec2-metadata-token: $token" \
            http://169.254.169.254/latest/meta-data/public-hostname 2>/dev/null || true)
        [[ -n "$addr" ]] || addr=$(curl -fsS -m 2 -H "X-aws-ec2-metadata-token: $token" \
            http://169.254.169.254/latest/meta-data/public-ipv4 2>/dev/null || true)
    fi
    [[ -n "$addr" ]] || addr=$(hostname -I 2>/dev/null | awk '{print $1}')
    echo "${addr:-localhost}"
}

# ----------------------------------------------------------------------------- .env
# Value of KEY in .env, or empty if missing (a missing key must not trip `set -o pipefail`).
env_get() { { grep -E "^$1=" "$ENV_FILE" 2>/dev/null || true; } | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

env_set() {
    local key="$1" value="$2" escaped
    escaped=$(printf '%s' "$value" | sed -e 's/[\/&|]/\\&/g')
    if grep -qE "^${key}=" "$ENV_FILE"; then
        sed -i -E "s|^${key}=.*|${key}=${escaped}|" "$ENV_FILE"
    else
        printf '%s=%s\n' "$key" "$value" >> "$ENV_FILE"
    fi
}

random_secret() { openssl rand -hex "${1:-24}"; }

create_env() {
    log "Creating .env with fresh secrets"
    cp "$APP_DIR/.env.example" "$ENV_FILE"

    env_set APP_ENV production
    env_set APP_DEBUG false
    env_set APP_KEY "base64:$(openssl rand -base64 32)"
    env_set LOG_STACK daily
    env_set LOG_LEVEL info

    env_set DB_HOST mysql
    env_set DB_PASSWORD "$(random_secret)"
    env_set DB_ROOT_PASSWORD "$(random_secret)"

    env_set BROADCAST_CONNECTION reverb
    env_set REVERB_APP_ID "$(shuf -i 100000-999999 -n 1)"
    env_set REVERB_APP_KEY "$(random_secret 10)"
    env_set REVERB_APP_SECRET "$(random_secret 20)"
    env_set REVERB_HOST reverb   # server → Reverb over the internal Docker network
    env_set REVERB_PORT 8080
    env_set REVERB_SCHEME http
    env_set VITE_REVERB_HOST ""  # browser → page's own origin (Caddy proxies /app)
    env_set VITE_HMR_HOST ""
}

# Secrets stay private to root, but the app containers run as www-data (uid/gid 33 in the
# php image and on Ubuntu), which must be able to read the mounted .env.
secure_env() {
    chown root:33 "$ENV_FILE"
    chmod 640 "$ENV_FILE"
}

configure_site() {
    local site url secure
    if [[ $FORCE_HTTP -eq 0 && -z "$DOMAIN" ]]; then
        site=$(env_get SITE_ADDRESS)
        [[ -n "$site" && "$site" != ":80" ]] && DOMAIN="$site" # remembered from an earlier run
    fi

    if [[ -n "$DOMAIN" ]]; then
        site="$DOMAIN"; url="https://$DOMAIN"; secure=true
    else
        site=":80"; url="http://$(public_address)"; secure=false
    fi

    env_set SITE_ADDRESS "$site"
    env_set APP_URL "$url"
    env_set SESSION_SECURE_COOKIE "$secure"
    SITE_URL="$url"
}

# ----------------------------------------------------------------------------- app
wait_for_mysql() {

    for _ in $(seq 1 60); do
        if [[ "$("${COMPOSE[@]}" ps --format '{{.Health}}' mysql 2>/dev/null)" == "healthy" ]]; then
            return 0
        fi
        sleep 2
    done
    die "MySQL did not become healthy (see: docker compose -f docker-compose.prod.yml logs mysql)"
}

wait_for_app() {
    local code
    for _ in $(seq 1 30); do
        if [[ -n "$DOMAIN" ]]; then
            code=$(curl -sk -o /dev/null -w '%{http_code}' --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/up" || true)
        else
            code=$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1/up || true)
        fi
        [[ "$code" == "200" ]] && return 0
        sleep 2
    done
    return 1
}

deploy_app() {
    cd "$APP_DIR"

    log "Building images (first build takes a few minutes)"
    "${COMPOSE[@]}" build

    log "Starting the database"
    "${COMPOSE[@]}" up -d mysql
    wait_for_mysql

    log "Running migrations"
    "${COMPOSE[@]}" run --rm --no-deps app php artisan migrate --force

    log "Seeding (users and the game are only created once)"
    "${COMPOSE[@]}" run --rm --no-deps app php artisan db:seed --force

    log "Starting all services"
    "${COMPOSE[@]}" up -d --remove-orphans
    # .env is bind-mounted and cached at container start; Compose does not notice when it
    # changes, so always recreate the app containers (the database is left running).
    "${COMPOSE[@]}" up -d --force-recreate --no-deps app reverb queue scheduler

    docker image prune -f >/dev/null 2>&1 || true
}

# ----------------------------------------------------------------------------- main
install_base_packages
install_docker
ensure_swap
configure_firewall

if [[ $PULL -eq 1 ]]; then
    [[ -d "$APP_DIR/.git" ]] || die "--pull needs a git checkout"
    log "Pulling the latest code"
    git -C "$APP_DIR" pull --ff-only
fi

[[ -f "$ENV_FILE" ]] || create_env
configure_site
secure_env

deploy_app

if wait_for_app; then
    log "Up and running: $SITE_URL"
else
    if [[ -n "$DOMAIN" ]]; then
        warn "Not answering on https://$DOMAIN yet. Check that DNS points here and ports 80/443 are open,"
        warn "then watch the certificate request: docker compose -f docker-compose.prod.yml logs -f web"
    else
        warn "Not answering on $SITE_URL yet: docker compose -f docker-compose.prod.yml logs"
    fi
fi

cat <<EOF

  Site:          $SITE_URL
  Player logins: docker compose -f docker-compose.prod.yml exec app cat storage/app/seeded-credentials.txt
  Logs:          docker compose -f docker-compose.prod.yml logs -f
  Redeploy:      sudo ./deploy/deploy.sh --pull

EOF
