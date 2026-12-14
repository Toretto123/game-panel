# GamePanel — PHP webadmin és Debian 12 Game VPS

A webadmin PHP-alapú. A rögzített SSH hostkulcsos kapcsolatot a PHP-seclib biztosítja, ezért a tárhelyen nem kell PHP `ssh2` bővítmény. A Debian VPS-en egy szűk műveletlistát kezelő PHP CLI agent fut; nincs Python webszolgáltatás. A teljes webes alkalmazás a `public/` könyvtárban van, a táblák automatikusan létrejönnek MySQL-kapcsolódáskor.

## Funkciók

- Admin- és felhasználói belépés, jelszóhash, CSRF-védelem, szervertulajdonosi jogosultság és műveleti napló.
- CS 1.6 szerver létrehozása, indítása, leállítása, újraindítása és újratelepítése `systemd` segítségével.
- Szerverenkénti MariaDB-adatbázis és FTPS-fiók létrehozása.
- FastDL könyvtár és HTTPS-hivatkozás létrehozása; a panel beállítja a `sv_downloadurl` értéket is.
- A VPS SSH-beállításai a webes MySQL-adatbázisba kerülnek. A privát kulcs és a passphrase AES-256-GCM-mel titkosított.
- PHP-, adatbázis- és VPS-kapcsolatot ellenőrző Figyelő oldal.

## Szükséges környezet

**Webtárhely:** PHP 8.1 vagy újabb, `pdo_mysql`, `openssl`, HTTPS, kimenő TCP-kapcsolat a VPS SSH-portjára, valamint MySQL vagy MariaDB adatbázis.

**Game VPS:** Debian 12, egyszeri telepítéshez root hozzáférés, CS 1.6 fájlok a `/home/templates/cs16` könyvtárban (benne futtatható `hlds_run`), publikus IP-cím és FastDL DNS-név.

A Composer a PHP-seclib csomag összeállítására szolgál; a letölthető projekt tartalmazza a `vendor/` könyvtárat, ezért a tárhelyen nem kell Composert futtatni.

## Webtárhely telepítése

1. Hozz létre egy MySQL/MariaDB-adatbázist és egy hozzáférő felhasználót a tárhely kezelőfelületén. A felhasználónak legalább `CREATE`, `SELECT`, `INSERT`, `UPDATE` és `DELETE` jogosultság kell az adatbázisra.
2. A projekt `public/` könyvtárának **teljes tartalmát** töltsd fel a tárhely `web/` dokumentumgyökerébe. A `src/`, `vendor/` és `assets/` könyvtárat is töltsd fel.
3. Másold a `db.php.example` fájlt `db.php` néven, és kizárólag a MySQL hostot, portot, adatbázisnevet, felhasználónevet és jelszót írd be. A weboldal címét nem kell megadni. A `db.php` közvetlen webes elérését a mellékelt `.htaccess` tiltja.
4. Nyisd meg a weboldalt. Az alkalmazás automatikusan létrehozza a szükséges táblákat; SQL-fájlt nem kell importálni. Első alkalommal a belépési oldalon hozd létre az admin fiókot legalább 14 karakteres jelszóval. Később ugyanott lehet bejelentkezni.

A VPS SSH-kulcs titkosítási kulcsa alapértelmezésben a MySQL-felhasználónévből és jelszóból származik. Ha később módosítod ezeket, a korábban mentett SSH privát kulcsot újra meg kell adnod a VPS kapcsolat oldalon. Ha ezt el akarod kerülni, a `db.php` opcionális `encryption_key` mezőjébe állíts be egy saját, 32 byte-os base64 kulcsot még a VPS-kulcsok mentése előtt.

Az adatbázis csak a webes panel adatait tárolja. A játékszerverek saját adatbázisait külön a Game VPS hozza létre.

## 4. SSH-kulcs-hozzáférés beállítása

Generálj külön Ed25519 kulcspárt a saját gépeden; ne a VPS root felhasználóját vagy jelszavát használd:

```sh
ssh-keygen -t ed25519 -N '' -f gamepanel_ed25519
```

Az admin felület **VPS kapcsolat** oldalán add meg:

- a VPS hostnevét vagy IP-címét és SSH-portját (általában 22);
- a `gamepanel_ed25519.pub` publikus kulcsot és a `gamepanel_ed25519` privát kulcsot — utóbbi titkosítva kerül az adatbázisba;
- a VPS SSH hostkulcsának ujjlenyomatát, amelyet a VPS konzolján olvashatsz ki és külön ellenőrizz:

  ```sh
  ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub -E sha256
  ```

- a FastDL HTTPS-alapcímét, például `https://download.pelda.hu`.

Ne használj root SSH-belépést. A telepítő létrehoz egy zárolt `gamepanel` fiókot, amelynek kulcsa kizárólag a korlátozott agentet indíthatja; porttovábbítás, agent forwarding, X11 és interaktív shell nincs engedélyezve.

## 5. A Game VPS agent telepítése

Telepítés előtt másold a CS 1.6 szerverfájljait a Debian 12 VPS `/home/templates/cs16` könyvtárába, és tedd futtathatóvá a `hlds_run` fájlt. Töltsd fel a projekt `vps/` könyvtárát a VPS-re, majd rootként futtasd:

```sh
sudo bash install-debian12.sh
```

Add meg a panel **publikus** kulcsát, a FastDL domainnevet és a VPS publikus IPv4-címét. A telepítő felrakja a PHP CLI-t, MariaDB-t, Nginxet és vsftpd-t; beállítja a korlátozott SSH-fiókot, a root tulajdonú allowlistelt PHP agentet, a `systemd` sablont és a FastDL leképezést.

Irányítsd a FastDL domain DNS A rekordját a VPS-re, majd a FastDL használata előtt telepíts megbízható HTTPS tanúsítványt:

```sh
apt install certbot python3-certbot-nginx
certbot --nginx -d download.pelda.hu
```

Az FTPS-hez cseréld le a `/etc/vsftpd.conf` snake-oil tanúsítványútvonalait a VPS FTP-hostnevéhez tartozó tanúsítványra és kulcsra, majd indítsd újra a vsftpd-t:

```sh
systemctl restart vsftpd
```

A tűzfalon csak a szükséges portokat nyisd meg: TCP 22 (lehetőleg a webtárhely kimenő IP-címére szűkítve), 80/443, 21, 40100–40200; UDP 27015–27100.

Ezután a panel **VPS kapcsolat** oldalán használd a **Mentés és SSH teszt** gombot. Siker esetén a kapcsolat és a CS 1.6 sablon állapota jelenik meg.

## Használat

- Az **Új szerver** a CS 1.6 sablonból másolatot készít, és lefoglal egy portot a 27015–27100 tartományból.
- A szerverműveletek csak a bejelentkezett felhasználó saját szervereire érvényesek; az admin minden szervert kezelhet.
- A MySQL- és FTPS-hozzáférési adatokat a panel csak létrehozásukkor mutatja meg.
- A **FastDL link** létrehozza a letöltési könyvtárat és beállítja a szerver FastDL URL-jét. A pályákat és modfájlokat FTPS-en a szerver `fastdl/cstrike/` mappájába töltsd fel.
- Az újratelepítés visszaállítja a megbízható sablont, de megtartja a FastDL fájlokat. A saját szerverfájlokról előtte készíts biztonsági másolatot.
- A szerverállapot az utolsó sikeres panelműveletet mutatja; élő SSH-ellenőrzéshez nyisd meg a **Figyelő** oldalt.

## Biztonság

- A MySQL-jelszót tartalmazó `db.php` fájlt ne töltsd fel GitHubra; a `.gitignore` kizárja.
- Használj erős MySQL-jelszót, és csak a `public/db.php` fájlba írd be.
- A panelt és a FastDL-t HTTPS-en használd, az SSH hostkulcs-ellenőrzését ne kapcsold ki.
- Ne használj `777` jogosultságokat, root SSH-belépést vagy nem megbízható játékszerver-sablont.
