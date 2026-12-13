# GamePanel Web

Egyszerű PHP + MariaDB weboldal admin belépéssel és webes állapotfigyelővel. **Nem kezel Game VPS-t vagy játékszervert**; nincs benne SSH, VPS-agent, FTP- vagy FastDL-funkció.

## Mit tud?

- Admin bejelentkezés és biztonságos jelszó-hash.
- Admin által létrehozható további webes felhasználók.
- Áttekintő oldal és kijelentkezés.
- Figyelőoldal: PHP, PDO MySQL, adatbázis-kapcsolat és szükséges táblák ellenőrzése.
- Állapotellenőrzések és belépési események naplózása.
- CSRF-védelem, session-cookie védelem és HTML-kimenet escape-elése.

## Követelmények

- PHP 8.1+
- PDO MySQL kiterjesztés
- MariaDB vagy MySQL
- HTTPS ajánlott

Nincs Composer-függőség, `vendor/` könyvtár, SSH2 modul vagy VPS-kapcsolat.

## ISPConfig telepítés

1. A domain webgyökere ISPConfigban általában `web/`. Töltsd fel a projekt `public/` mappájának **tartalmát** közvetlenül a domain `web/` mappájába. Ott közvetlenül legyen `index.php`, `login.php`, `dashboard.php` és `assets/`.
2. A projekt `src/` könyvtárát és `config.example.php` fájlját tedd a `web/` mappa szülőkönyvtárába, a webgyökéren kívül. A szerkezet:

   ```text
   webX/
   ├── config.example.php
   ├── config.local.php       # saját példány, titkos; ne töltsd fel GitHubra
   ├── src/
   │   ├── bootstrap.php
   │   └── Database.php
   └── web/                   # ISPConfig domain webgyökere
       ├── index.php
       ├── login.php
       └── assets/
   ```

3. Készíts adatbázist és adatbázis-felhasználót a tárhely kezelőfelületén. Másold a `config.example.php` fájlt `config.local.php` néven, és töltsd ki a saját adatbázis-neveddel, felhasználóddal, jelszavaddal és a panel HTTPS-címével.
4. Importáld a `schema.sql` fájlt phpMyAdminnal.
5. A konfigurációban adj meg legalább 32 karakteres véletlen `setup_token`-t. Ha van PHP terminálod, készíthetsz tokent ezzel: `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. Az első admin létrehozásához nyisd meg a `https://SAJAT-DOMAIN/setup.php` oldalt, add meg a tokent, a felhasználónevet, e-mail-címet és legalább 14 karakteres jelszót.
6. Sikeres admin létrehozás után töröld a `setup_token` sort a `config.local.php` fájlból. Ezután lépj be a `/login.php` oldalon.
7. Az adminisztrátor a **Felhasználók** menüben tud új webes felhasználót felvenni.

Ha a PHP nem tudja olvasni a `webX/src/` mappát, kérdezd meg a tárhelyszolgáltatót a PHP `open_basedir` beállításáról. Ne tedd a konfigurációt vagy a privát forrásmappát a webgyökérbe, és ne állíts `777` jogosultságot.

## Beállításminta

```php
<?php
declare(strict_types=1);

return [
    'base_url' => 'https://panel.example.com',
    'setup_token' => 'IDE_IRJ_32_VAGY_TOBB_VELETLEN_KARAKTERT',
    'database' => [
        'dsn' => 'mysql:host=localhost;dbname=SAJAT_ADATBAZIS;charset=utf8mb4',
        'username' => 'SAJAT_ADATBAZIS_FELHASZNALO',
        'password' => 'SAJAT_ADATBAZIS_JELSZO',
    ],
];
```

A jelszót és a tokent csak a `config.local.php`-ba írd, ne chatbe vagy a publikus GitHub-tárolóba.
