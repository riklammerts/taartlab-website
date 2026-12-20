# Taartlab Loyalty: installatie en herstel

Deze map (`app/`) is niet via de website bereikbaar (`app/.htaccess`).

## Waar staat wat

| Wat | Waar |
| --- | --- |
| Code | GitHub, branch `loyalty` voor test, later `main` voor live |
| Geheimen | Thuismap op Cloud86: `taartlab-private/config-test.php` (test) en `taartlab-private/config.php` (live) |
| Voorbeeld configuratie | `app/config.voorbeeld.php` |
| Databasewijzigingen | `app/migrations/NNN_naam.sql`, met terugdraaibestand `NNN_naam.down.sql` |

## Eerste installatie (test.taartlab.nl)

1. Plesk: Git voor test.taartlab.nl, repository `riklammerts/taartlab-website`, branch `loyalty`, map = documentroot van test.taartlab.nl.
2. Kopieer `app/config.voorbeeld.php` naar `taartlab-private/config-test.php` en vul database, gebruiker, wachtwoord en een lange `setup_token` in.
3. Open `https://test.taartlab.nl/beheer/setup.php`, vul de setup_token, je e-mail en een wachtwoord in.
4. Zet de sleutel in een authenticator-app en bevestig met de code. De setuppagina is daarna uitgeschakeld.

## Nieuwe migratie uitvoeren

1. Maak in Plesk een back-up van de database (Databases, Export dump).
2. Pull en Deploy in Plesk.
3. Log in op `/beheer/` en druk op Migraties uitvoeren.

## Terugdraaien

1. Exporteer eerst een dump.
2. Voer het `.down.sql`-bestand van de migratie uit in phpMyAdmin.
3. Verwijder de regel van die versie uit `schema_migrations`.
4. Zet de code terug naar de vorige commit en Deploy.

## Herstellen uit een back-up

Plesk, Databases, Import dump, kies de laatste dump.
