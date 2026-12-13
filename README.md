# GamePanel — PHP tárhely + Debian 12 Game VPS

Ez egy PHP 8.2+ webadmin forrásprojekt, amely phpseclib 3-mal, SSH-kulccsal vezérli a Debian 12-es VPS-en futó CS 1.6 szervereket. A webpanel és a játékszerver külön gépen fut. A VPS-re telepített, root tulajdonú kezelőprogram csak a panel műveleteit engedi; a webes SSH-kulcs nem kap általános root shellt.

## Funkciók

- Bejelentkezés, admin által létrehozott felhasználók, szerepkör-ellenőrzés és CSRF-védelem.
- Szerver létrehozása a `/home/templates/cs16` sablonból, egyedi `27015–27100` UDP-porttal.
- Indítás, leállítás, újraindítás és újratelepítés `systemd` szolgáltatásként.
- Szerverenként MySQL-adatbázis/fiók és FTPS-fiók; a generált jelszó csak a létrehozás után egyszer jelenik meg.
- FastDL könyvtár és URL létrehozása, valamint `sv_downloadurl` beállítása a `cstrike/server.cfg` fájlban.
- Reszponzív, magyar nyelvű dashboard szerverlistával és műveleti előzményekkel.
- Játékmodul-bővítés: jelenleg a panel CS 1.6-ra van beállítva; az új játékokhoz külön VPS-agent modul és indítási konfiguráció szükséges.

## 1. Webtárhely követelményei

- PHP 8.2 vagy újabb, PHP-FPM megfelelő.
- `pdo_mysql`, `openssl`, `json`; kimenő TCP-kapcsolat a Game VPS SSH-portjára (alapértelmezésben 22).
- Composer a telepítéshez, vagy a Composerrel elkészített `vendor/` könyvtár feltöltése.
- HTTPS a panel domainjén.
- A `phpseclib/phpseclib` Composer-csomag; a PHP SSH2 modul **nem szükséges**.

A `cURL` nem része az SSH-kapcsolatnak. A phpseclib közvetlen SSH-kliensként csatlakozik, ezért a tárhelyszolgáltatónak a kimenő SSH-forgalmat engednie kell.

## 2. Game VPS előfeltételei

- Debian 12, root telepítési hozzáférés.
- Működő CS 1.6 fájlkészlet a `/home/templates/cs16` helyen, benne futtatható `hlds_run`.
- A sablon `cstrike/` mappája és a játék futásához szükséges függőségek.
- Game VPS publikus IPv4-cím és FastDL-hez használt, erre a gépre mutató domain.
- A tárhelyről generált SSH Ed25519 kulcspár. A **privát** kulcs maradjon a webtárhely privát fájltárában, `public_html`-on kívül.

Az installer telepíti a MariaDB-t, Nginxet, vsftpd-t és az agentet. A webes panel adatbázisa a cPanel-tárhely adatbázisa; a VPS-en létrejövő külön MySQL-fiókokat a játékszerverek használják.

## 3. VPS telepítése

1. A webtárhely terminálján vagy saját gépeden készíts Ed25519 kulcsot:

   ```sh
   ssh-keygen -t ed25519 -N '' -f ~/.ssh/gamepanel_ed25519
   ```

   A `.pub` nyilvános kulcsot kell majd megadni. A privát kulcsot ne küldd el, és ne töltsd fel a webgyökérbe.

2. Másold fel a projekt `vps/` mappáját a VPS-re, majd rootként futtasd:

   ```sh
   sudo bash install-game-vps.sh
   ```

   Add meg a nyilvános kulcsot, a FastDL-domaint és a VPS publikus IPv4-címét. A script beállítja a korlátozott SSH-kulcsot, a `gamepanel` felhasználót, az agentet, a `systemd` szolgáltatást, az Nginx FastDL útvonalat és a FTPS szervert.

3. Irányítsd a FastDL domain DNS A rekordját a VPS-re. Telepíts HTTPS-t; például:

   ```sh
   apt install certbot python3-certbot-nginx
   certbot --nginx -d letoltes.pelda.hu
   ```

   A FastDL-link HTTPS-t használ. A FastDL-fájlokat FTP-n a szerver saját `fastdl/` mappájába töltsd, például `fastdl/cstrike/maps/` alá.

4. FTPS-hez cseréld a `/etc/vsftpd.conf` snakeoil tanúsítványútvonalait a FastDL domain Let's Encrypt tanúsítványára, majd:

   ```sh
   systemctl restart vsftpd
   ```

   FTP kliensben válaszd az **Explicit FTP over TLS** módot, és engedélyezd a passzív módot.

5. A VPS tűzfalán engedélyezd a szükséges portokat: SSH TCP 22 (lehetőleg csak a tárhely kimenő IP-jéről), HTTP/HTTPS TCP 80/443, FTPS TCP 21 és 40100–40200, CS 1.6 UDP 27015–27100. A szolgáltatód hálózati tűzfala is igényelhet külön szabályt.

6. Rögzítsd a VPS hostkulcs-ujjlenyomatát:

   ```sh
   ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub -E sha256
   ```

   A `SHA256:...` érték kerül a panel konfigurációjába. Ellenőrzött kulcsot használj, ne kapcsold ki az ellenőrzést.

## 4. Panel telepítése cPanelen

Ha a cPanel domain gyökerét nem lehet `public/` mappára állítani, használd a külön **`game-panel-cpanel-upload.zip`** kiadást és annak `README-CPANEL.md` útmutatóját. Ez a változat a `public_html` gyökérhez készült, a privát kódot pedig azon kívül hagyja.

1. Másold fel a projektet úgy, hogy a domain dokumentumgyökere a projekt `public/` könyvtára legyen. A `src/`, `bin/`, `vps/`, `vendor/`, SQL- és konfigurációs fájlok ne legyenek közvetlenül weben kiszolgálva.
2. Telepítsd a Composer-függőségeket projektgyökérben:

   ```sh
   composer install --no-dev --optimize-autoloader
   ```

   Ha a cPanelen nincs terminál, futtasd ezt saját gépen, majd töltsd fel a `vendor/` könyvtárat is.
3. Hozz létre MariaDB-adatbázist és felhasználót, majd importáld a `schema.sql` fájlt.
4. Másold a `config.example.php` fájlt `config.local.php` néven a projektgyökérbe, a `public/` könyvtáron kívül, és töltsd ki az adatbázis-adatokat. VPS nélkül az SSH-konfiguráció elhagyható.
5. Állíts be egy hosszú, véletlen `setup_token` értéket, majd nyisd meg a `https://panel.pelda.hu/setup.php` oldalt az első admin fiók létrehozásához. Siker után töröld a `setup_token` értékét a konfigurációból.
6. VPS használatához később helyezd el a privát kulcsot a webgyökéren kívül, `0600` jogosultsággal, és add meg a VPS hostot és ellenőrzött SSH-ujjlenyomatot.
7. (Alternatíva) Adminfiók létrehozható interaktív terminálból is:

   ```sh
   php bin/create-admin.php ADMINNEV admin@pelda.hu
   ```

8. Nyisd meg HTTPS-en a panelt, jelentkezz be adminnal, és hozz létre felhasználót a **Felhasználók** menüben.

Példa `config.local.php`-ra (valódi jelszavakkal csak a tárhelyen töltsd ki):

```php
<?php
return [
    'base_url' => 'https://panel.pelda.hu',
    'setup_token' => 'HOSSZU_VELETLEN_EGYSZERI_TOKEN',
    'database' => [
        'dsn' => 'mysql:host=localhost;dbname=toretto;charset=utf8mb4',
        'username' => 'toretto',
        'password' => 'A_SAJAT_ADATBAZIS_JELSZAVAD',
    ],
];
```

VPS nélküli webes módhoz az `ssh` rész elhagyható. A szervervezérlő gombok addig inaktívak maradnak, amíg később be nem állítod a Game VPS-t.

## 5. Használat

- Az **Új szerver** gomb a sablonból létrehozza a példányt; a szerver ezután a tulajdonos **Indítás** gombjára indul el.
- A **MySQL-fiók** és **FTP-fiók** gombok külön VPS-fiókot generálnak. A jelszó csak egyszer jelenik meg; ha elveszett, az adott fiók jelenleg nem visszaolvasható.
- A **FastDL-link létrehozása** létrehozza a könyvtárat, beírja az `sv_downloadurl` értéket a `cstrike/server.cfg` fájlba, és megjeleníti a linket. Töltsd fel a fájlokat a FastDL FTP-fiókkal a `fastdl/cstrike/` könyvtárba.
- A dashboard státusza az utolsó sikeres panelműveletet mutatja, nem folyamatos monitorozás eredménye.
- A „Újratelepítés” visszamásolja a sablont és leállítja a szervert; mentsd le előtte az egyedi fájlokat.

## Biztonsági megjegyzések

- A panelhez ne használj VPS root jelszót. A telepítő korlátozott `gamepanel` SSH-kulcsot konfigurál, amely kizárólag az agentet futtathatja.
- A `config.local.php`, SSH privát kulcs, `vendor/` és forráskód legyen a webes dokumentumgyökéren kívül.
- Ne küldj valódi jelszót vagy privát kulcsot chatben.
- A nyilvános FastDL domain fájljai letölthetők; oda ne kerüljön titok.
- Éles használat előtt ellenőrizd a tárhely kimenő SSH-korlátozásait, a hostkulcsot, a VPS tűzfalát és az FTP TLS-tanúsítványt.

## Játékmodulok bővítése

Az új játéktípusokhoz ne fogadj el tetszőleges shellparancsot a weboldalról. Készíts az agentben külön, allowlistelt provisioner/indítási profilt, fájlokat azonosítóan validálva, és adj hozzá megfelelő `systemd` template-et vagy környezeti konfigurációt. A kliensből kizárólag ismert `game` azonosítót és típusos paramétereket küldj.
