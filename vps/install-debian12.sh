#!/usr/bin/env bash
set -euo pipefail

if [[ "${EUID}" -ne 0 ]]; then
  echo "Rootként futtasd: sudo bash install-debian12.sh" >&2
  exit 1
fi

read -r -p "A webadminhoz tartozó SSH publikus kulcs: " PANEL_PUBLIC_KEY
read -r -p "FastDL domainnév (A rekord a VPS-re mutasson): " FASTDL_DOMAIN
read -r -p "A VPS publikus IPv4 címe: " VPS_PUBLIC_IP
if [[ ! "${PANEL_PUBLIC_KEY}" =~ ^ssh-(ed25519|rsa)[[:space:]]+[A-Za-z0-9+/=]+([[:space:]].*)?$ ]]; then
  echo "Érvénytelen SSH publikus kulcs." >&2
  exit 1
fi
if [[ ! "${FASTDL_DOMAIN}" =~ ^[A-Za-z0-9.-]+$ ]]; then
  echo "Érvénytelen domain." >&2
  exit 1
fi
if [[ ! "${VPS_PUBLIC_IP}" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]]; then
  echo "Érvénytelen IPv4-cím." >&2
  exit 1
fi
IFS=. read -r -a octets <<< "${VPS_PUBLIC_IP}"
for octet in "${octets[@]}"; do
  if (( 10#${octet} > 255 )); then
    echo "Érvénytelen IPv4-cím." >&2
    exit 1
  fi
done
if [[ ! -x /home/templates/cs16/hlds_run ]]; then
  echo "Hiányzik vagy nem futtatható a /home/templates/cs16/hlds_run." >&2
  exit 1
fi

apt-get update
DEBIAN_FRONTEND=noninteractive apt-get install -y php-cli mariadb-server nginx vsftpd sudo ssl-cert
install -d -m 0755 /home/servers /etc/gamepanel/servers /etc/vsftpd_user_conf /usr/local/lib/gamepanel
printf '%s\n' "${VPS_PUBLIC_IP}" > /etc/gamepanel/public-ip
chmod 0644 /etc/gamepanel/public-ip
install -m 0644 "$(dirname "$0")/agent.php" /usr/local/lib/gamepanel/agent.php
install -m 0644 "$(dirname "$0")/gamepanel@.service" /etc/systemd/system/gamepanel@.service
install -m 0755 "$(dirname "$0")/server-runner" /usr/local/sbin/gamepanel-server-runner
install -m 0755 "$(dirname "$0")/ssh-wrapper" /usr/local/sbin/gamepanel-ssh

if ! id gamepanel >/dev/null 2>&1; then
  useradd --create-home --shell /bin/sh gamepanel
  passwd -l gamepanel
fi
install -d -m 0700 -o gamepanel -g gamepanel /home/gamepanel/.ssh
printf 'command="/usr/local/sbin/gamepanel-ssh",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty %s\n' \
  "${PANEL_PUBLIC_KEY}" > /home/gamepanel/.ssh/authorized_keys
chown gamepanel:gamepanel /home/gamepanel/.ssh/authorized_keys
chmod 0600 /home/gamepanel/.ssh/authorized_keys

cat > /etc/sudoers.d/gamepanel-agent <<'SUDOERS'
Defaults:gamepanel lecture=never
gamepanel ALL=(root) NOPASSWD: /usr/bin/php /usr/local/lib/gamepanel/agent.php
SUDOERS
chmod 0440 /etc/sudoers.d/gamepanel-agent
visudo -cf /etc/sudoers.d/gamepanel-agent

cat > /etc/vsftpd.conf <<VSFTPD
listen=YES
listen_ipv6=NO
anonymous_enable=NO
local_enable=YES
write_enable=YES
local_umask=002
chroot_local_user=YES
allow_writeable_chroot=NO
check_shell=NO
pam_service_name=vsftpd
user_config_dir=/etc/vsftpd_user_conf
ssl_enable=YES
rsa_cert_file=/etc/ssl/certs/ssl-cert-snakeoil.pem
rsa_private_key_file=/etc/ssl/private/ssl-cert-snakeoil.key
force_local_logins_ssl=YES
force_local_data_ssl=YES
pasv_min_port=40100
pasv_max_port=40200
pasv_address=${VPS_PUBLIC_IP}
VSFTPD

cat > /etc/nginx/sites-available/gamepanel-fastdl <<NGINX
server {
    listen 80;
    server_name ${FASTDL_DOMAIN};
    location ~ ^/fastdl/(server-[0-9]+)/fastdl/(.*)$ {
        alias /home/servers/\$1/fastdl/\$2;
        autoindex off;
        default_type application/octet-stream;
        add_header X-Content-Type-Options nosniff always;
        limit_except GET HEAD { deny all; }
    }
}
NGINX
ln -sfn /etc/nginx/sites-available/gamepanel-fastdl /etc/nginx/sites-enabled/gamepanel-fastdl
nginx -t
systemctl daemon-reload
systemctl enable --now mariadb nginx vsftpd
systemctl reload nginx
echo
echo "A korlátozott gamepanel SSH-fiók elkészült."
echo "A FastDL-hez irányítsd a ${FASTDL_DOMAIN} DNS A rekordját erre: ${VPS_PUBLIC_IP}"
echo "Telepíts HTTPS tanúsítványt (pl. certbot --nginx -d ${FASTDL_DOMAIN}), mielőtt FastDL-t használsz."
echo "Tűzfal: TCP 22, 80/443, 21, 40100-40200; UDP 27015-27100."
echo "Ne engedélyezz SSH root belépést. A webpanel kulcsa csak a rögzített agentet futtathatja."
