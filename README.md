# PTV Blocks (wp-ptv-blocks)

WordPress-lisäosa, joka hakee Suomi.fi-palvelutietovarannon (PTV, rajapintaversio 12) palvelut WordPressiin kaksi kertaa vuorokaudessa ja tarjoaa Gutenberg-lohkon **PTV-palvelu**, jolla yhden palvelun tiedot asiointikanavineen (palvelupaikat, verkkoasiointi, puhelinasiointi, lomakkeet, verkkosivut) näytetään halutulla sivulla.

## Miten se toimii

1. **Synkronointi** (`Ptv_Sync`) hakee asetuksissa annettujen organisaatioiden ja/tai palvelukokonaisuuden julkaistut palvelut, niiden liitokset, liitetyt asiointikanavat ja pohjakuvaukset PTV:n OUT-rajapinnasta ja tallentaa ne piilotettuihin sisältötyyppeihin (`ptv_service`, `ptv_channel`, `ptv_gd`). Ajo on tilakone, joka jatkuu WP-Cronissa, jos se ei ehdi valmistua yhdellä pyynnöllä. Sivuston renderöinti ei koskaan kutsu rajapintaa.
2. **Lohko** `ptv/service` renderöidään palvelimella (`render.php`). Sisällöntuottaja valitsee palvelun hakukentästä. Kieli valitaan sivun lokaalin mukaan (fi/sv/en, Polylang- ja WPML-yhteensopiva) tai pakotetaan lohkon asetuksista.

PTV:n käsittelysäännöt on toteutettu `Ptv_Renderer`-luokassa: pohjakuvauksen tekstit näytetään osana palvelua, liitoksen palveluajat ja yhteystiedot ylikirjoittavat kanavan omat, ja vain palveluun liitetyt kanavat näytetään.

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

WP-CLI: `wp ptv sync`, `wp ptv status`, `wp ptv ping`, `wp ptv postal-codes`.

## Rajapinta

- Dokumentaatio: https://docs.palvelutietovaranto.trn.suomi.fi/api-documentation/v12/ (OpenAPI: `./openapi.json`)
- Testi: `https://api-gw.palvelutietovaranto.trn.suomi.fi`, tuotanto: `https://api-gw.palvelutietovaranto.suomi.fi`
- Avain lähetetään `x-api-key`-otsakkeessa.
- V11 poistuu käytöstä huhtikuussa 2027. V12:n OUT-metodien lopulliset versiot julkaistaan tuotantoon 11/2026.
