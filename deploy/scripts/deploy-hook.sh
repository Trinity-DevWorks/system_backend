#!/usr/bin/env bash
# Entry point for automatic deploys from GitHub Actions.
#
# GitHub signs in with its own SSH key, which ~/.ssh/authorized_keys locks to this script:
#   command="bash /opt/erp/backend/deploy/scripts/deploy-hook.sh",restrict ssh-ed25519 AAAA... github-deploy
# so that key can only start an update: no shell, no other commands, no port forwarding.
# Whatever command the caller sends is ignored.
set -euo pipefail

LOG=/opt/erp/deploy.log
{
  echo "===== $(date -u '+%Y-%m-%d %H:%M:%S UTC') deploy requested from ${SSH_CLIENT%% *}"
} >>"$LOG"

# Output goes both to GitHub (visible in the Actions log) and to the server log.
bash /opt/erp/backend/deploy/scripts/update.sh 2>&1 | tee -a "$LOG"
