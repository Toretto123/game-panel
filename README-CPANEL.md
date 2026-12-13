# cPanel feltöltés meglévő `public_html` mappához

Ez a csomag akkor való, ha a domain dokumentumgyökerét nem tudod átállítani, és az a szokásos `public_html`.

## Kibontás és fájlok elhelyezése

1. Töltsd le a [cPanel ZIP csomagot](https://github.com/Toretto123/game-panel/raw/refs/heads/main/game-panel-cpanel-upload.zip).
2. cPanel File Managerben navigálj a saját home könyvtáradba (`/home/CPANEL_USER`), ami a `public_html` mappa szülője. Töltsd fel oda a ZIP-et és bontsd ki.
3. Kibontás után két mappa jelenik meg:

   ```text
   /home/CPANEL_USER/
   ├── game-panel/       # PHP forrás, vendor és privát konfiguráció
   ├── public-files/     # a weboldal nyilvános fájljai
   └── public_html/      # a domain meglévő webgyökere
   ```

4. A `public-files` **tartalmát** (beleértve a rejtett `.htaccess` fájlt is) másold át a meglévő `public_html` mappába. Ne a `public-files` mappát másold be almappaként.
5. A `game-panel` mappát hagyd a `public_html` mellett. Ne tedd a `public_html` alá.

Így a domain gyökerében közvetlenül ott lesz az `index.php`; a forráskód, `vendor/` és a konfiguráció pedig nem lesz a webgyökérben.

## Beállítás

1. A `/home/CPANEL_USER/game-panel/config.example.php` fájlt másold `config.local.php` néven ugyanebbe a `game-panel` mappába. Add meg a cPanel MariaDB adatait, a VPS IP-címét/SSH-portját, a privát SSH-kulcs teljes elérési útját és a VPS ellenőrzött SSH-ujjlenyomatát. A privát kulcs a `public_html`-on kívül legyen.
2. Hozz létre adatbázist cPanelben, majd importáld a `game-panel/schema.sql` fájlt phpMyAdminnal.
3. Hozz létre adminfiókot cPanel Terminalból:

   ```sh
   cd ~/game-panel
   php bin/create-admin.php ADMINNEV admin@pelda.hu
   ```

4. Nyisd meg HTTPS-en a weboldalt és jelentkezz be. A MySQL és FTPS fiókgenerálás, illetve a CS 1.6 vezérlés csak akkor működik, ha a Debian 12 Game VPS telepítése és az SSH-kapcsolat beállítása is kész.

## Ha nincs Terminal vagy nem működik

- Ha nincs cPanel Terminal, az adminfiók létrehozásához kérj segítséget a tárhelyszolgáltatótól; ne tegyél fel nyilvános, ideiglenes telepítőoldalt.
- Ha a PHP tárhely nem enged kimenő SSH-t a Game VPS-re, a szerverkezelő funkciók nem fognak működni.
- Ne állíts fájl- vagy mappajogosultságot `777`-re.
- A `config.local.php`-t, jelszavakat és privát kulcsokat ne töltsd fel a nyilvános GitHub-tárolóba.
