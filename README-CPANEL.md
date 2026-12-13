# cPanel feltöltés meglévő `public_html` mappához

Ez a csomag akkor való, ha a domain dokumentumgyökerét nem tudod átállítani, és az a szokásos `public_html`.

## Kibontás és fájlok elhelyezése

1. Töltsd le a [cPanel ZIP csomagot](https://raw.githubusercontent.com/Toretto123/game-panel/main/game-panel-cpanel-upload.zip).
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

1. A `/home/CPANEL_USER/game-panel/config.example.php` fájlt másold `config.local.php` néven ugyanebbe a `game-panel` mappába. Add meg az adatbázis-adatokat. A minta a megadott `localhost` kiszolgálóval és `toretto` adatbázis-/felhasználónévvel indul; a jelszó helyére a saját, frissen beállított adatbázis-jelszavad kerüljön. VPS nélkül az SSH-beállításokat hagyd ki.
2. Hozz létre adatbázist cPanelben, majd importáld a `game-panel/schema.sql` fájlt phpMyAdminnal.
3. A `config.local.php` fájlban állíts be egy hosszú, véletlen `setup_token` értéket. Importálás után nyisd meg a `https://sajat-domain/setup.php` oldalt, add meg a tokent, és hozz létre adminfiókot. Siker után távolítsd el a `setup_token` értéket a konfigurációból.

4. Nyisd meg HTTPS-en a weboldalt és jelentkezz be. VPS nélkül a kezelőfelület és az adatbázisos belépés elérhető; a szerverkezelés inaktív marad, amíg később be nem állítod a Debian 12 Game VPS-t.

## Ha nincs Terminal vagy nem működik

- Ha nincs cPanel Terminal, az adminfiók létrehozásához kérj segítséget a tárhelyszolgáltatótól; ne tegyél fel nyilvános, ideiglenes telepítőoldalt.
- Ha a PHP tárhely nem enged kimenő SSH-t a Game VPS-re, a szerverkezelő funkciók nem fognak működni.
- Ne állíts fájl- vagy mappajogosultságot `777`-re.
- A `config.local.php`-t, jelszavakat és privát kulcsokat ne töltsd fel a nyilvános GitHub-tárolóba.
