# PTV Blocks (wp-ptv-blocks)

WordPress-lisäosa, joka hakee Suomi.fi-palvelutietovarannon (PTV, rajapintaversio 12) palvelut WordPressiin kaksi kertaa vuorokaudessa ja tarjoaa Gutenberg-lohkon **PTV-palvelu**, jolla yhden palvelun tiedot asiointikanavineen (palvelupaikat, verkkoasiointi, puhelinasiointi, lomakkeet, verkkosivut) näytetään halutulla sivulla.

## Miten se toimii

1. **Synkronointi** (`Ptv_Sync`) hakee asetuksissa annettujen organisaatioiden ja/tai palvelukokonaisuuden julkaistut palvelut, niiden liitokset, liitetyt asiointikanavat ja pohjakuvaukset PTV:n OUT-rajapinnasta ja tallentaa ne piilotettuihin sisältötyyppeihin (`ptv_service`, `ptv_channel`, `ptv_gd`). Inkrementaalinen ajo (vain muuttunut ja arkistoitu sisältö) tehdään kahdesti vuorokaudessa ja täysi ajo kerran viikossa. Ajo on tilakone, joka jatkuu WP-Cronissa, jos se ei ehdi valmistua yhdellä pyynnöllä. Sivuston renderöinti ei koskaan kutsu rajapintaa. Jos ajo epäonnistuu, vanha sisältö pysyy käytössä ja ylläpitäjä saa sähköpostin.
2. **Lohko** `ptv/service` renderöidään palvelimella (`render.php`). Sisällöntuottaja valitsee palvelun hakukentästä. Kieli seuraa sivun kieltä (Polylang) tai sivuston kieltä; varakielenä sivuston oletuskieli ja suomi.
3. **Konekäännös**: jos Polylang Pron konekäännös (DeepL) on päällä, synkronointi kääntää puuttuvat kieliversiot niille Polylangin kielille, joita PTV:ssä ei ole (esimerkiksi ukraina). Vain muuttuneet tekstit lähetetään, PTV:n oma kieliversio voittaa aina, ja oletuksena käännetään vain lohkoissa käytetyt palvelut. Merkkibudjetti per ajo rajoittaa kulutusta. Käännös kattaa palvelun, pohjakuvauksen ja kanavien tekstikentät, puhelinnumeroiden ja linkkien lisätiedot, palveluaikojen otsikot ja lisätiedot, osoitteiden lisätiedot sekä liitosten omat tekstit. Osoitteita, numeroita ja URL-osoitteita ei käännetä. Konekäännetty sisältö merkitään lukijalle; merkinnän voi piilottaa suodattimella `ptv_show_machine_translation_notice`.

PTV:n käsittelysäännöt on toteutettu `Ptv_Renderer`-luokassa: pohjakuvauksen tekstit näytetään osana palvelua, liitoksen palveluajat ja yhteystiedot ylikirjoittavat kanavan omat, ja vain palveluun liitetyt kanavat näytetään. Päätökset ja perustelut ovat `docs/adr/`-hakemistossa ja termit `GLOSSARY.md`:ssä.

## Käyttöönotto

1. Tilaa API-avain PTV:n itsepalvelusta: tuotanto `https://palvelutietovaranto.suomi.fi/self-service`, asiakastestiympäristö `https://palvelutietovaranto.trn.suomi.fi/self-service`. Avain on ympäristökohtainen ja voimassa vuoden.
2. Asenna ja aktivoi lisäosa. Avaa **PTV > Asetukset ja synkronointi**.
3. Valitse ympäristö, syötä API-avain (tai määrittele `define('PTV_API_KEY', '...')` wp-config.php:ssä) ja organisaation content id:t.
4. Paina **Synkronoi nyt** tai aja `wp ptv sync`.
5. Lisää sivulle lohko **PTV-palvelu** ja valitse palvelu.

Valinnainen: `wp ptv postal-codes` lataa postinumeroluettelon, jolloin osoitteisiin tulee postitoimipaikan nimi.

## Kehitys

```bash
npm install
npm run build        # tai npm run start
php tests/run.php    # PHP-testit ilman riippuvuuksia
```

Kehityssivusto on Local-sovelluksen sivusto **PTV** (`http://ptv.local`, polku `~/Wordpress/ptv`). Lisäosa on symlinkattu sen `wp-content/plugins`-hakemistoon. WP-CLI ajetaan Localin omilla binääreillä: `scripts/local-wp.sh plugin list`, `scripts/local-wp.sh ptv sync`. Vaihtoehtoisesti `npm run env:start` käynnistää wp-env-ympäristön Dockerissa.

WP-CLI: `wp ptv sync [--incremental]`, `wp ptv status`, `wp ptv ping`, `wp ptv postal-codes`, `wp ptv translate [<service-id>] [--lang=uk,en] [--budget=20000] [--dry-run]`.

Synkronoinnin ja käännösten loki kirjoitetaan tiedostoon: Seravolla oletuksena `/data/log/ptv-sync.log` (Seravo rotatoi `/data/log`-hakemiston lokit), muualla PHP:n error_logiin. Polun voi asettaa wp-config.php:ssä: `define('PTV_LOG_FILE', '/polku/ptv-sync.log');` (tyhjä merkkijono = vain error_log). Viimeiset rivit näkee komennolla `wp ptv log --lines=100`. Asetussivu näyttää lisäksi viimeisimmän ajon lokin tietokannasta.

Seravolla WP-Cron toimii sellaisenaan. Vaihtoehtoisesti synkronoinnin voi ajaa palvelimen cronista: `0 6,18 * * * /usr/local/bin/wp ptv sync --incremental` ja `0 3 * * 0 /usr/local/bin/wp ptv sync`.

## Lisenssi

Lähdekoodi on luettavissa ja käytettävissä arviointiin ja kehitykseen. Tuotantokäyttö millä tahansa sivustolla, kunnat mukaan lukien, vaatii CircleOnen lisenssin. Katso `LICENSE`.

## Rajapinta

- Dokumentaatio: https://docs.palvelutietovaranto.trn.suomi.fi/api-documentation/v12/ (OpenAPI: `./openapi.json`)
- Testi: `https://api-gw.palvelutietovaranto.trn.suomi.fi`, tuotanto: `https://api-gw.palvelutietovaranto.suomi.fi`
- Avain lähetetään `x-api-key`-otsakkeessa.
- V11 poistuu käytöstä huhtikuussa 2027. V12:n OUT-metodien lopulliset versiot julkaistaan tuotantoon 11/2026.
