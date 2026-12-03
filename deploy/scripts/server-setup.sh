#!/usr/bin/env bash
# One-time setup of a fresh Ubuntu 24.04 server (Amazon Lightsail). Run as the default
# "ubuntu" user:   sudo bash server-setup.sh
#
# - installs security updates now and turns on automatic security updates
# - SSH: keys only (no passwords), no root login
# - 2 GB swap file (the frontend build and Postgres need headroom on a 4 GB server)
# - Docker Engine + Compose plugin from Docker's official apt repository
# - /opt/erp for the code, /opt/erp/backups for nightly backups (cron 03:30)
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "Run with sudo." >&2
  exit 1
fi

APP_USER="${SUDO_USER:-ubuntu}"
export DEBIAN_FRONTEND=noninteractive

echo "== Updates"
apt-get update
apt-get -y upgrade
apt-get install -y ca-certificates curl git unattended-upgrades openssl
dpkg-reconfigure -f noninteractive unattended-upgrades

echo "== SSH: keys only"
cat > /etc/ssh/sshd_config.d/99-erp-hardening.conf <<'EOF'
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin no
EOF
systemctl reload ssh || systemctl reload sshd

echo "== Swap (2 GB)"
if ! swapon --show | grep -q /swapfile; then
  fallocate -l 2G /swapfile
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
  sysctl -w vm.swappiness=10
  echo 'vm.swappiness=10' > /etc/sysctl.d/99-swap.conf
fi

echo "== Docker"
if ! command -v docker >/dev/null; then
  install -m 0755 -d /etc/apt/keyrings
  curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
  chmod a+r /etc/apt/keyrings/docker.asc
  . /etc/os-release
  echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu ${VERSION_CODENAME} stable" \
    > /etc/apt/sources.list.d/docker.list
  apt-get update
  apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi
usermod -aG docker "$APP_USER"

echo "== Folders and nightly backup"
mkdir -p /opt/erp/backups
chown -R "$APP_USER:$APP_USER" /opt/erp
cat > /etc/cron.d/erp-backup <<EOF
30 3 * * * ${APP_USER} /opt/erp/backend/deploy/scripts/backup.sh >> /opt/erp/backups/backup.log 2>&1
EOF

echo "Done. Log out and back in (docker group), then follow deploy/README.md."
