#!/usr/bin/env bash
set -euo pipefail

if [[ "${EUID}" -ne 0 ]]; then
  echo "Futtasd rootként: sudo bash install-game-vps.sh" >&2
  exit 1
fi

read -r -p "A webtárhelyről származó SSH nyilvános kulcs: " PANEL_PUBLIC_KEY
read -r -p "FastDL domainnév (pl. letoltes.pelda.hu): " FASTDL_DOMAIN
read -r -p "A Game VPS publikus IPv4 címe (FTP/Passzív FTP): " GAME_PUBLIC_IP
if [[ ! "${PANEL_PUBLIC_KEY}" =~ ^ssh-(ed25519|rsa)[[:space:]]+[A-Za-z0-9+/=]+([[:space:]].*)?$ ]]; then
  echo "Érvénytelen SSH publikus kulcs." >&2
  exit 1
fi
if [[ ! "${FASTDL_DOMAIN}" =~ ^[A-Za-z0-9.-]+$ ]]; then
  echo "Érvénytelen domain." >&2
  exit 1
fi
if ! python3 -c 'import ipaddress,sys; assert ipaddress.ip_address(sys.argv[1]).version == 4' "${GAME_PUBLIC_IP}" 2>/dev/null; then
  echo "Érvénytelen IPv4-cím." >&2
  exit 1
fi
if [[ ! -x /home/templates/cs16/hlds_run ]]; then
  echo "Hiányzik vagy nem futtatható: /home/templates/cs16/hlds_run (CS 1.6 sablon)" >&2
  exit 1
fi

apt-get update
DEBIAN_FRONTEND=noninteractive apt-get install -y mariadb-server nginx vsftpd sudo ssl-cert
install -d -m 0755 /home/servers /etc/gamepanel/servers /etc/vsftpd_user_conf
install -m 0755 "$(dirname "$0")/gamepanel-agent" /usr/local/sbin/gamepanel-agent
install -m 0755 "$(dirname "$0")/gamepanel-runner" /usr/local/sbin/gamepanel-runner
install -m 0644 "$(dirname "$0")/gamepanel@.service" /etc/systemd/system/gamepanel@.service
printf 'https://%s\n' "${FASTDL_DOMAIN}" > /etc/gamepanel/fastdl-base-url
printf '%s\n' "${GAME_PUBLIC_IP}" > /etc/gamepanel/game-public-ip
chmod 0644 /etc/gamepanel/fastdl-base-url
chmod 0644 /etc/gamepanel/game-public-ip

if ! id gamepanel >/dev/null 2>&1; then
  useradd --create-home --shell /bin/sh gamepanel
  passwd -l gamepanel
fi
install -d -m 0700 -o gamepanel -g gamepanel /home/gamepanel/.ssh
printf 'command="sudo -n /usr/local/sbin/gamepanel-agent --stdin",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty %s\n' \
  "${PANEL_PUBLIC_KEY}" > /home/gamepanel/.ssh/authorized_keys
chown gamepanel:gamepanel /home/gamepanel/.ssh/authorized_keys
chmod 0600 /home/gamepanel/.ssh/authorized_keys

cat > /etc/sudoers.d/gamepanel-agent <<'SUDOERS'
Defaults:gamepanel env_keep += "SSH_ORIGINAL_COMMAND"
gamepanel ALL=(root) NOPASSWD: /usr/local/sbin/gamepanel-agent --stdin
SUDOERS
chmod 0440 /etc/sudoers.d/gamepanel-agent
visudo -cf /etc/sudoers.d/gamepanel-agent

cat > /etc/vsftpd.conf <<VSFTPD
listen=YES
listen_ipv6=NO
anonymous_enable=NO
local_enable=YES
write_enable=YES
local_umask=022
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
pasv_address=${GAME_PUBLIC_IP}
VSFTPD

cat > /etc/nginx/sites-available/gamepanel-fastdl <<NGINX
server {
    listen 80;
    server_name ${FASTDL_DOMAIN};
    location /fastdl/ {
        alias /home/servers/;
        autoindex off;
        types { }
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
echo "GamePanel node installed."
echo "Add a trusted HTTPS certificate for ${FASTDL_DOMAIN}; the FastDL link uses HTTPS."
echo "Allow TCP 22, 80/443, 21, 40100-40200 and UDP 27015-27100 in the firewall as needed."
echo "Keep root SSH login disabled; the gamepanel account is restricted to the agent."
