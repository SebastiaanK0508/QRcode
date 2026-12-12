# QR Studio

Een eigen webapp voor **statische en dynamische QR-codes**: maken, stijlen, bewaren, meten,
printen en scannen. De QR-codes worden volledig in de browser gegenereerd (eigen encoder, geen
externe libraries of diensten).

- **Statisch**: de inhoud staat in de code zelf. Werkt altijd en overal, maar is achteraf niet te wijzigen.
- **Dynamisch**: de code bevat een korte link naar je eigen server (`…/r.php?c=abc123`). Je kunt de
  bestemming later aanpassen zonder opnieuw te printen, de code pauzeren of laten verlopen, en je
  ziet hoe vaak en waarmee hij gescand wordt. Dit werkt alleen als de app online bereikbaar is.

## Wat kan het?

| Pagina | Functie |
| --- | --- |
| **Dashboard** | Overzicht, snel een nieuwe code starten, recente codes en favorieten |
| **Maken** | Website (met optionele UTM-tracking), tekst, wifi, e-mail, bellen, sms, WhatsApp, contact (vCard), locatie en agenda-afspraak; statisch of dynamisch. Live voorbeeld met automatische scantest |
| **Dynamisch** | Bestemming achteraf wijzigen, pauzeren, verloopdatum, alternatieve link als de code niet actief is, eigen korte code. Extra typen: **Linkpagina** (één code, meerdere knoppen) en **Bestand** (PDF/afbeelding, later te vervangen). Contact, agenda, wifi en tekst openen een nette mobiele pagina |
| **Statistieken** | Scans per dag/week en per uur, unieke bezoekers, apparaat, besturingssysteem en browser, per code of alles samen. Export naar CSV (Excel) |
| **Stijl** | Kleuren, kleurverloop, aparte hoekkleur, 6 vormen voor de puntjes, 4 vormen voor de hoeken, logo in het midden, snelle stijlen |
| **Bibliotheek** | Zoeken, filteren op soort, tag of favoriet, bewerken, dupliceren, verwijderen. Meerdere codes selecteren voor printen of een ZIP |
| **Printen** | Poster (A3 t/m A6) met titel, uitleg en voettekst; tafelkaart om te vouwen; etiketvellen (o.a. 3×8, 3×7, 4×10, visitekaartjes, eigen indeling). Printen of opslaan als PDF |
| **Bulk** | Een lijst (of plakwerk uit Excel) omzetten naar tientallen statische of dynamische codes: ZIP met PNG/SVG, etiketten printen of alles opslaan |
| **Scannen** | QR-codes lezen met de camera of uit een afbeelding (Chrome/Edge/Android) |
| **Instellingen** | Standaardstijl, standaard PNG-grootte, back-up downloaden en terugzetten |

Downloads: PNG (256–4096 px, scherp op elk formaat) en SVG (vector, ideaal voor drukwerk).

## Gebruikers

QR Studio is een multi-user app: iedereen heeft een eigen account met eigen codes, statistieken,
instellingen en opslag. Andere gebruikers zien jouw codes niet.

- **Het eerste account** dat wordt aangemaakt (via `register.php`) wordt automatisch **beheerder**.
- **Account**: naam, e-mailadres en wachtwoord wijzigen, opslaggebruik bekijken, account verwijderen.
- **Beheer** (alleen beheerders): overzicht van de hele installatie, gebruikers toevoegen (met een
  tijdelijk wachtwoord), uitschakelen, beheerder maken, wachtwoord resetten en verwijderen.
  Hier zet je ook het **aanmelden** open of dicht (standaard: `registration` in `inc/config.php`).
- Elke gebruiker heeft max. 250 MB opslag voor bestanden achter dynamische codes (`upload_quota_mb`).
- Is een account uitgeschakeld, dan werken de dynamische codes van dat account ook niet meer.

## Installatie

Vereist: PHP 8.1+ met `pdo_mysql`, en MariaDB 10.5+ of MySQL 8+.

1. Maak een database en databasegebruiker aan (bijv. in DirectAdmin/cPanel, of als root):

   ```sql
   CREATE DATABASE qrstudio CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'qrstudio'@'localhost' IDENTIFIED BY 'een-sterk-wachtwoord';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON qrstudio.* TO 'qrstudio'@'localhost';
   ```

2. Kopieer `inc/config.local.example.php` naar `inc/config.local.php` en vul de databasegegevens in.
   Dit bestand staat in `.gitignore`: wachtwoorden komen nooit in git.
3. Zet de map op de webserver (`qrstudio.webius.nl`) en zorg dat PHP mag schrijven in `data/`
   (voor uploads).
4. Open de site. De tabellen worden bij het eerste bezoek automatisch aangemaakt uit
   `database.sql`. Je kunt dat bestand ook zelf importeren (bijv. in phpMyAdmin).
5. Maak meteen het eerste account aan: dat wordt de beheerder. Wil je niet dat anderen zich
   aanmelden? Zet aanmelden dan dicht in **Beheer**.
6. `public_url` in `inc/config.php` staat op `https://qrstudio.webius.nl`. Dat adres komt in alle
   dynamische QR-codes te staan, dus verander het niet meer nadat er codes geprint zijn.
7. Uploads zijn max. 20 MB per bestand, maar ook beperkt door `upload_max_filesize` en
   `post_max_size` in php.ini (vaak 2 MB). Verhoog die als je grotere PDF's wilt gebruiken.

Lokaal testen:

```bash
php -S localhost:8000
# open http://localhost:8000
```

Zet voor lokaal testen in `inc/config.local.php` ook `'public_url' => ''`, zodat dynamische codes
naar je lokale adres wijzen in plaats van naar de live site.

## Database

- Alle id's zijn **UUID's** (versie 7: tijdgeordend, dus snel in indexen), opgeslagen als `CHAR(36)`
  en aangemaakt in PHP (`uuid()` in `inc/bootstrap.php`).
- Tabellen: `users`, `codes`, `scans`, `files` (uploads per gebruiker), `user_settings`,
  `app_settings` en `login_attempts`. Codes, scans, bestanden en instellingen worden automatisch
  verwijderd als een gebruiker wordt verwijderd (`ON DELETE CASCADE`).
- Korte codes (`slug`) zijn uniek over alle gebruikers heen en hoofdlettergevoelig (`ascii_bin`).
- Alle tijden staan in lokale tijd (`timezone` in `inc/config.php`, standaard Europe/Amsterdam).

## Beveiliging

- Wachtwoorden worden gehasht met `password_hash` (bcrypt). Na 8 mislukte inlogpogingen binnen een
  kwartier wordt een e-mailadres tijdelijk geblokkeerd (ook per IP-adres, dat alleen gehasht wordt
  opgeslagen).
- Elke API-aanroep en elk formulier is beschermd met een CSRF-token; elke query is beperkt tot de
  ingelogde gebruiker.
- De mappen `data/` en `inc/` worden via `.htaccess` afgeschermd (Apache). Zoekmachines worden
  geweerd (`noindex`).
- `r.php` (de korte links) is bewust openbaar. Doorsturen gebeurt alleen naar http(s)-adressen;
  uploads zijn beperkt tot PDF, PNG, JPG, GIF en WebP (gecontroleerd op de inhoud, niet de naam).
- Privacy van scanners: er worden **geen IP-adressen** opgeslagen. Unieke bezoekers worden geteld met
  een anonieme code die elke dag wisselt. Link-previews (WhatsApp, Slack enz.) en bots tellen niet mee.

## Structuur

```
index.php, maken.php, bibliotheek.php, printen.php, bulk.php, scannen.php, instellingen.php
statistieken.php         scanstatistieken van dynamische codes
login.php, register.php, logout.php, account.php
beheer.php               gebruikersbeheer (alleen beheerders)
api.php                  JSON-API (opslaan, lijst, uploads, statistieken, instellingen, back-up)
r.php                    openbare korte links: telt de scan en stuurt door of toont een landingspagina
database.sql             databaseschema (wordt automatisch uitgevoerd bij de eerste start)
inc/                     config, bootstrap (database, accounts, sessie), layout, landingspagina's
assets/js/qr-encoder.js  QR-encoder (ISO/IEC 18004, versie 1–40, L/M/Q/H)
assets/js/qr-render.js   stijlen → SVG/PNG, scantest
assets/js/qr-types.js    soorten codes en het opbouwen/herkennen van de inhoud
assets/js/ui.js          gedeelde formulieren en stijlinstellingen
assets/js/pages/         code per pagina
data/uploads/            geüploade bestanden (niet in git)
```
