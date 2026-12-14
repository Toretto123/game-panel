# GamePanel — PHP webadmin és Debian 12 Game VPS

A webadmin PHP-alapú, a VPS-hez rögzített SSH hostkulcson keresztül kapcsolódik. A webtárhelyre nem kell PHP `ssh2` bővítmény vagy Composer: a szükséges függőségek a `web/` könyvtárban vannak.

## Webtárhely követelményei

- PHP 8.1 vagy újabb, `pdo_mysql` és `openssl` bővítménnyel.
- MySQL vagy MariaDB-adatbázis, olyan felhasználóval, amely táblákat hozhat létre.
- HTTPS és kimenő TCP-kapcsolat a Game VPS SSH-portjára.

## Webes telepítés

1. Hozz létre egy MySQL/MariaDB-adatbázist és egy hozzá tartozó felhasználót a tárhely kezelőfelületén.
2. Töltsd fel a repository **`web/` könyvtárának teljes tartalmát** a domain dokumentumgyökerébe (gyakran `web`, `public_html` vagy `www`). A tárhely webes gyökere közvetlenül az `index.php`-re mutasson. Más könyvtár nem kell a webtárhelyre.
3. Másold a `db.php.example` fájlt `db.php` néven ugyanebbe a könyvtárba, és töltsd ki az adatbázis host, port, név, felhasználónév és jelszó értékeit. Domain URL-t, külön titkosítási kulcsot vagy setup tokent nem kell megadni.
4. Nyisd meg a domaint HTTPS-en. Az alkalmazás automatikusan létrehozza az adatbázis tábláit, majd a főoldalon megjelenik az első admin regisztrációja. Hozz létre egyedi felhasználónevet, e-mail-címet és legalább 14 karakteres jelszót.

**Fontos:** feltöltés után először hozd létre az adminfiókot a főoldalon. Utána a látogatók a belépés oldalon található regisztrációs hivatkozással saját, korlátozott felhasználói fiókot hozhatnak létre; az adminfiók nem regisztrálható újra. Külön `setup.php` nincs.

A tárhelyre a `web/` teljes könyvtárát töltsd fel, ne csak a PHP oldalakat: a `src/`, `vendor/`, `assets/`, `schema.sql` és `.htaccess` is szükséges. A `db.php` érzékeny adatokat tartalmaz, ezért ne töltsd fel GitHubra; Apache tárhelyen a mellékelt `.htaccess` tiltja a közvetlen elérését.

## VPS-kapcsolat és játékszerverek

A webes panel önmagában nem futtatja a játékszervereket. A CS 1.6 szerverek kezeléséhez külön Debian 12 Game VPS szükséges, amelyre a repository `vps/` könyvtárában található korlátozott agentet rootként egyszer telepíteni kell. A VPS-en szükséges még a CS 1.6 sablon a `/home/templates/cs16` könyvtárban (benne futtatható `hlds_run`), publikus IP-cím és FastDL DNS-név.

Az admin felület **VPS kapcsolat** oldalán add meg a VPS hostnevét/IP-címét, SSH-portját, a külön `gamepanel` felhasználóhoz tartozó Ed25519 kulcsokat, a VPS SSH hostkulcsának ellenőrzött ujjlenyomatát és a FastDL HTTPS-alapcímét. A VPS privát kulcs AES-256-GCM-mel titkosítva kerül a webes adatbázisba. A titkosítási kulcs az adatbázis nevéből, felhasználónevéből és jelszavából származik; ezeket később ne változtasd meg, különben a már mentett VPS-kulcs nem lesz visszafejthető.

A VPS telepítése előtt másold a CS 1.6 szerverfájlokat a `/home/templates/cs16` könyvtárba. Töltsd fel a `vps/` könyvtárat a Game VPS-re, majd ott rootként futtasd:

```sh
sudo bash install-debian12.sh
```

Ez telepíti a korlátozott SSH-agentet és a játékszerverekhez szükséges szolgáltatásokat. A VPS tűzfalán csak a szükséges SSH-, HTTP(S)-, FTPS- és játékszerver-portokat engedélyezd, az SSH-t lehetőleg a webtárhely kimenő IP-jére szűkítve. Ne használj root SSH-belépést.

## Használat és biztonság

- A regisztrált felhasználó a **CS 1.6 szerver rendelése** gombbal azonnal szervert hozhat létre a VPS-en, a CS 1.6 sablonból; ehhez az adminnak előbb be kell állítania a VPS-kapcsolatot.
- A szerverműveletek jogosultságellenőrzéssel futnak.
- A MySQL- és FTPS-hozzáférési adatokat a panel csak létrehozásukkor mutatja meg.
- A **FastDL link** létrehozza a letöltési könyvtárat és beállítja a szerver FastDL URL-jét.
- A `db.php` maradjon a tárhelyen, ne kerüljön a GitHubra; az adatbázis-jelszót kezeld titkos adatként.
- A panelt és a FastDL-t HTTPS-en használd. Ne használj `777` fájljogosultságot, root SSH-belépést vagy nem megbízható játékszerver-sablont.
