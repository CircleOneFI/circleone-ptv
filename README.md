# CircleOne PTV-palvelut

WordPress-lisäosa, joka tuo Suomi.fi-palvelutietovarannon (PTV, rajapintaversio 12) palvelutiedot organisaation omalle sivustolle. Lisäosa pitää paikallisen kopion PTV-sisällöstä ajan tasalla useita kertoja päivässä ja tarjoaa Gutenberg-lohkon **PTV-palvelu**, jolla yhden palvelun tiedot asiointikanavineen näytetään halutulla sivulla. Puuttuvat kieliversiot voidaan konekääntää Polylang Pron DeepL-palvelulla.

Lisäosa on kehitetty Säkylän kunnan pilotissa ja se on yleiskäyttöinen: organisaatio valitaan asetuksista.

Lisäosan on tehnyt CircleOne. Se ei ole Digi- ja väestötietoviraston (DVV) eikä Suomi.fi-palvelujen virallinen tuote.

## Sisällys

- [Yleiskuva](#yleiskuva)
- [Vaatimukset](#vaatimukset)
- [Käyttöönotto](#käyttöönotto)
- [Lohkon käyttö](#lohkon-käyttö)
- [Ulkoasu](#ulkoasu)
- [Synkronointi](#synkronointi)
- [Kielet ja konekäännös](#kielet-ja-konekäännös)
- [Ylläpito ja valvonta](#ylläpito-ja-valvonta)
- [Viite](#viite)
- [Kehitys](#kehitys)
- [Vianetsintä](#vianetsintä)
- [Lisenssi](#lisenssi)

## Yleiskuva

Lisäosa ei kutsu PTV:n rajapintaa sivun latauksessa. Synkronointi hakee sisällön rajapinnasta tietokantaan, ja lohko renderöidään paikallisesta kopiosta. Sivusto toimii siis myös silloin, kun PTV ei vastaa.

```mermaid
flowchart LR
    PTV[("PTV OUT API v12<br>api-gw.palvelutietovaranto.suomi.fi")]
    DeepL[("DeepL<br>Polylang Pron kautta")]

    subgraph WP["WordPress"]
        Cron["WP-Cron<br>2x/vrk inkrementaalinen<br>1x/vko täysi"]
        Sync["Ptv_Sync<br>tilakone"]
        Translator["Ptv_Translator"]
        Store[("Paikallinen kopio<br>ptv_service<br>ptv_channel<br>ptv_gd")]
        Block["Lohko ptv/service<br>render.php"]
        Page["Sivu"]
    end

    Cron --> Sync
    Sync -- "x-api-key" --> PTV
    Sync --> Store
    Sync --> Translator
    Translator --> DeepL
    Translator --> Store
    Store --> Block
    Block --> Page
```

Keskeiset käsitteet (tarkemmin tiedostossa [GLOSSARY.md](GLOSSARY.md)):

| Termi | PTV:n koodinimi | Merkitys |
|---|---|---|
| Palvelu | `Service` | Organisaation tarjoama palvelu, kolme alatyyppiä: palvelu, lupa tai muu velvoite, ammattipätevyys |
| Asiointikanava | `ServiceChannel` | Paikka tai tapa, jossa palvelun saa: palvelupaikka, verkkoasiointi, verkkosivu, puhelinasiointi, tulostettava lomake |
| Liitos | `Connection` | Palvelun ja kanavan kytkentä, voi sisältää kanavakohtaisia lisätietoja |
| Pohjakuvaus | `GeneralDescription` | DVV:n mallipohja, jonka tekstejä palvelu täydentää |

## Vaatimukset

| Vaatimus | Versio tai huomio |
|---|---|
| WordPress | 7.2 tai uudempi |
| PHP | 8.4 tai uudempi |
| PTV API-avain | Ympäristökohtainen, voimassa vuoden. Tilataan PTV:n itsepalvelusta. |
| Polylang Pro | Valinnainen. Tarvitaan monikielisyyteen ja konekäännökseen (versio 3.6 tai uudempi, DeepL-avain Polylangin asetuksissa). |
| WP-Cron | Oletuksena käytössä. Seravolla toimii sellaisenaan. |

## Käyttöönotto

### 1. Tilaa API-avain

API-avain tilataan PTV:n itsepalvelusta. Avaimen tilaa integraation tilaajaorganisaatio (kunta), ei IT-toimittaja.

| Ympäristö | Itsepalvelu | Rajapinta |
|---|---|---|
| Tuotanto | https://palvelutietovaranto.suomi.fi/self-service | `https://api-gw.palvelutietovaranto.suomi.fi` |
| Asiakastesti (trn) | https://palvelutietovaranto.trn.suomi.fi/self-service | `https://api-gw.palvelutietovaranto.trn.suomi.fi` |

Avain on ympäristökohtainen: tuotannon avain ei toimi testiympäristössä eikä päinvastoin.

### 2. Asenna ja aktivoi lisäosa

Lataa `circleone-ptv.zip` [uusimmasta julkaisusta](https://github.com/CircleOneFI/circleone-ptv/releases/latest) ja asenna se WordPressin lisäosahallinnasta. Kehitystä varten voit myös kloonata repon hakemistoon `wp-content/plugins/circleone-ptv` ja ajaa `npm install` ja `npm run build`. Aktivointi ajastaa synkronoinnit.

### 3. Määritä avain

Suositeltu tapa on vakio `wp-config.php`-tiedostossa, jolloin avain ei päädy tietokantaan:

```php
define( 'PTV_API_KEY', 'avain-tähän' );
```

Vaihtoehtoisesti avaimen voi syöttää asetussivulla **PTV > Asetukset ja synkronointi**. Tallennus testaa avaimen heti valittua ympäristöä vasten.

### 4. Valitse organisaatio

Syötä asetussivulle organisaation PTV content id (UUID), yksi per rivi. Lisäksi voi antaa palvelukokonaisuuden tunnuksen, jolloin myös sen palvelut synkronoidaan.

Content id:n löytää Y-tunnuksella rajapinnasta:

```bash
curl -H 'x-api-key: AVAIN' \
  'https://api-gw.palvelutietovaranto.suomi.fi/api/v12/organization/search?page=1&pageSize=10&businessIds=0139937-5'
```

### 5. Aja ensimmäinen synkronointi

Paina **Synkronoi nyt (täysi)** tai aja:

```bash
wp ptv sync
```

Sama ajo hakee myös koodistot eli kielten, kuntien, alueiden ja postitoimipaikkojen nimet. Erillistä komentoa ei tarvita.

### 6. Lisää lohko sivulle

Luo sivu, lisää lohko **PTV-palvelu** ja valitse palvelu hakukentästä. Katso [Lohkon käyttö](#lohkon-käyttö).

## Lohkon käyttö

Lohko lisätään kuten mikä tahansa Gutenberg-lohko (kategoria **Palvelutietovaranto**). Sivupalkin asetuksista valitaan palvelu ja näytettävät osiot. Esikatselu näkyy editorissa.

| Asetus | Oletus | Vaikutus |
|---|---|---|
| Valitse palvelu | tyhjä | Haku synkronoiduista palveluista nimellä |
| Nimi, otsikkotaso | päällä, H2 | Palvelun nimi otsikkona |
| Tiivistelmä, Kuvaus, Toimi näin, Kenelle ja millä ehdoin | päällä | Palvelun ja pohjakuvauksen tekstiosiot. Lupapalveluille lisäksi käsittelyaika, määräaika ja voimassaoloaika. |
| Maksullisuus, Lainsäädäntö | maksullisuus päällä | Maksullisuuden yhteydessä myös palveluseteli |
| Vastuuorganisaatio ja tuottajat | pois | Päävastuuorganisaatio, muut vastuuorganisaatiot ja palvelun tuottajat |
| Palvelukielet, Alue, Päivityspäivä | päällä | Kielet, joilla palvelun saa; alue, jolla palvelu on saatavilla; päivä, jolloin tiedot on viimeksi julkaistu PTV:ssä |
| Näytä asiointikanavat, kanavatyypit | kaikki tyypit | Kanavat ryhmiteltyinä tyypeittäin |
| Ryhmien järjestys | verkkoasiointi, verkkosivut, puhelinasiointi, lomakkeet, palvelupaikat | Lyhyet ryhmät ensin; palvelupaikkoja voi olla kymmeniä. Ryhmän sisällä kanavat ovat aakkosjärjestyksessä. |
| Näytä haitarina | palvelupaikat | Valitut kanavatyypit näytetään avattavina otsikkoina (HTML `details`/`summary`, ei JavaScriptiä) |
| Vain yksi auki kerrallaan | päällä | Saman ryhmän kortit sulkevat toisensa selaimen `details name` -toiminnolla (Chrome 120+, Safari 17.2+, Firefox 130+; vanhemmat selaimet pitävät useita auki) |
| Palveluajat, kanavan kuvausteksti | ajat päällä, kuvaus pois | Kanavakohtaiset tiedot. Verkkoasioinnille näytetään aina tunnistautumis- ja allekirjoitusvaatimus sekä saavutettavuustaso. |

Renderöinti noudattaa PTV:n käsittelysääntöjä:

- Pohjakuvauksen teksti näytetään ensin ja palvelun oma teksti täydentää sitä.
- Liitoksen palveluajat, yhteystiedot ja maksullisuus korvaavat kanavan omat tiedot, kun ne on annettu.
- Vain palveluun liitetyt kanavat näytetään. Pohjakuvauksen kanavaehdotuksia ei näytetä.
- Jos kuvaus alkaa samalla tekstillä kuin tiivistelmä, toisto poistetaan.
- Palvelukielet, saatavuusalue ja postitoimipaikka näytetään koodistojen nimillä. Koodia, jolle ei ole nimeä, ei näytetä lukijalle, ja rivi, jolle ei jää yhtään nimeä, jää pois.
- Suomalainen lanka- tai matkapuhelinnumero näytetään ryhmiteltynä: suomen- ja ruotsinkielisellä sivulla kansallisessa muodossa (`02 83 281`, `044 517 1014`), muilla kielillä kansainvälisessä (`+358 2 83 281`). Linkin `tel:`-osoite on aina kansainvälinen. Muut numerot, kuten ulkomaiset, palvelunumerot (0800, 0600), yritysnumerot (010, 020, 029) ja pituudeltaan poikkeavat, näytetään sellaisina kuin ne ovat PTV:ssä.

Lohko tallentaa sivulle vain palvelun tunnuksen ja valinnat:

```html
<!-- wp:ptv/service {"serviceId":"4d863dd1-74ab-4133-ab79-18922535c533","showLegislation":true} /-->
```

## Ulkoasu

Teema antaa lohkolle sivuston ilmeen CSS-muuttujilla. Muuttujat asetetaan yhdessä paikassa, esimerkiksi `body`-elementille, eikä lohkon omia sääntöjä tarvitse kirjoittaa yli:

```css
body {
	--ptv-card-bg: #fff;
	--ptv-card-border-width: 0;
	--ptv-card-shadow: 0 1px 3px rgba(0, 0, 0, 0.15);
	--ptv-button-radius: 999px;
	--ptv-heading-size: 1.5rem;
}
```

Lohko lukee muuttujat mutta ei määrittele niitä omille elementeilleen, joten arvo periytyy mistä tahansa lohkon yläpuolelta. Ilman teeman arvoja lohko näyttää samalta kuin versiossa 0.3.0. Editorin esikatselu käyttää samaa tyylitiedostoa, joten muuttujat vaikuttavat siinäkin, kun teema lataa ne editoriin (`add_editor_style()`).

Muuttujia on kahta lajia. Useimmilla on lisäosan oma oletusarvo. Osalla oletus on teeman tai selaimen oma tyyli, ja taulukoissa lukee silloin ”teeman oma”: esimerkiksi otsikoiden koko ja linkkien väri tulevat teemasta, kunnes muuttuja asetetaan. Nämä muuttujat vaativat selaimen, joka tukee CSS:n tyylikyselyjä (`@container style()`): Chrome ja Edge 111 tai uudempi, Safari 18 tai uudempi ja Firefoxin tuore versio (testattu versiolla 162). Vanhempi selain näyttää teeman oman tyylin.

### Kanavakortti

Tavallinen kanavakortti ja haitarina näytettävä kortti lukevat samat muuttujat. Oletukset eroavat niissä kohdissa, joissa kortit ovat ennenkin eronneet.

| Muuttuja | Oletus | Vaikutus |
|---|---|---|
| `--ptv-card-bg` | läpinäkyvä | Tavallisen kortin tausta. Haitarissa taustan antaa kortin tila. |
| `--ptv-card-border-color` | `rgba(0, 0, 0, 0.12)` | Tavallisen kortin reunuksen väri |
| `--ptv-card-border-width` | `1px` | Reunuksen leveys. Arvo `0` poistaa reunuksen. |
| `--ptv-card-radius` | `6px`, haitarissa `12px` | Kulmien pyöristys |
| `--ptv-card-shadow` | ei varjoa | Kortin varjo (`box-shadow`) |
| `--ptv-card-padding` | `1em 1.25em`, haitarissa `1.1em 1.5em` | Kortin sisäreunus |
| `--ptv-card-gap` | `1em` | Korttien väli |

### Haitari

| Muuttuja | Oletus | Vaikutus |
|---|---|---|
| `--ptv-card-closed` | `#eaf6fd` | Suljetun kortin tausta |
| `--ptv-card-hover` | `#d3edfd` | Suljetun kortin tausta, kun osoitin tai kohdistus on kortissa |
| `--ptv-card-open` | `--ptv-card-bg`, muuten `#fff` | Avoimen kortin tausta |
| `--ptv-card-border` | `--ptv-card-border-color`, muuten `#cfdcec` | Avoimen kortin reunuksen väri. Suljetun kortin reunus on läpinäkyvä. |
| `--ptv-accent` | `#2b6cb0` | Plus- ja miinuskuvakkeen väri |
| `--ptv-accordion-icon-size` | `1em` | Kuvakkeen koko |

### Painike

Painike on verkkoasioinnin ja verkkosivun kanavakortin linkki (”Siirry verkkoasiointiin”).

| Muuttuja | Oletus | Vaikutus |
|---|---|---|
| `--ptv-button-bg` | läpinäkyvä | Tausta |
| `--ptv-button-color` | teeman oma (linkin väri) | Tekstin väri |
| `--ptv-button-border-color` | tekstin väri | Reunuksen väri |
| `--ptv-button-border-width` | `2px` | Reunuksen leveys |
| `--ptv-button-radius` | `4px` | Kulmien pyöristys |
| `--ptv-button-padding` | `0.5em 1.25em` | Sisäreunus |
| `--ptv-button-gap` | `0.25em` | Tekstin ja teeman painikkeeseen lisäämän sisällön, esimerkiksi ikonin, väli. Pelkkää tekstiä sisältävään painikkeeseen ei vaikuta. |
| `--ptv-button-min-height` | ei vähimmäiskorkeutta | Vähimmäiskorkeus reunuksineen. Teksti pysyy pystysuunnassa keskellä. |
| `--ptv-button-weight` | `600` | Tekstin paino |
| `--ptv-button-bg-hover` | sama kuin lepotilassa | Tausta, kun osoitin on painikkeen päällä |
| `--ptv-button-color-hover` | sama kuin lepotilassa | Tekstin väri, kun osoitin on painikkeen päällä |
| `--ptv-button-border-color-hover` | sama kuin lepotilassa | Reunuksen väri, kun osoitin on painikkeen päällä |

### Otsikot

Lohkossa on neljä otsikkotasoa, jotka saavat tyylinsä teeman otsikoista: jos palvelun nimi on H2, osio on H3, kanavatyyppi H4 ja kanavan nimi H5. Jos teeman otsikkokoot eivät pienene tasaisesti, lohkon tasot voi asettaa järjestykseen näillä muuttujilla. Sivuston muut otsikot eivät muutu.

| Muuttuja | Oletus | Vaikutus |
|---|---|---|
| `--ptv-title-size` | teeman oma | Palvelun nimen koko |
| `--ptv-heading-size` | teeman oma | Osion otsikon koko (esimerkiksi Toimi näin, Asiointikanavat) |
| `--ptv-type-size` | teeman oma | Kanavatyypin otsikon koko (esimerkiksi Verkkoasiointi, Palvelupaikka) |
| `--ptv-channel-name-size` | teeman oma | Kanavan nimen koko kortissa |
| `--ptv-heading-weight` | teeman oma | Kaikkien neljän tason paino |
| `--ptv-heading-color` | teeman oma | Kaikkien neljän tason väri |

### Teksti

| Muuttuja | Oletus | Vaikutus |
|---|---|---|
| `--ptv-summary-size` | `1.1em` | Tiivistelmän koko |
| `--ptv-summary-weight` | `500` | Tiivistelmän paino |
| `--ptv-label-weight` | `600` | Nimiöiden (esimerkiksi Puhelin, Palveluajat) ja palveluaikojen väliotsikoiden paino |
| `--ptv-muted-color` | himmennys 75 %:n peittävyydellä | Himmeän tekstin väri, esimerkiksi puhelinnumeron lisätieto. Kun väri on asetettu, himmennys poistuu. |
| `--ptv-muted-size` | `0.9em` | Himmeän tekstin koko |
| `--ptv-text-max-width` | teeman oma | Tiivistelmän ja tekstiosioiden sisällön enimmäisleveys |

### Linkit ja kohdistus

Kohdistuskehä koskee lohkon linkkejä, painiketta ja haitarin otsikkoa.

| Muuttuja | Oletus | Vaikutus |
|---|---|---|
| `--ptv-link-color` | teeman oma | Linkkien väri. Ei koske painiketta. |
| `--ptv-link-color-hover` | teeman oma | Linkkien väri, kun osoitin on linkin päällä. Aseta tämä aina, kun asetat linkkien värin. |
| `--ptv-focus-color` | teeman tai selaimen oma | Kohdistuskehän väri. Kun väri tai leveys on asetettu, kehä piirretään yhtenäisenä viivana. |
| `--ptv-focus-width` | teeman tai selaimen oma. Jos vain väri on asetettu, `2px`. | Kohdistuskehän leveys. Jos vain leveys on asetettu, väri on tekstin väri. |
| `--ptv-focus-offset` | teeman tai selaimen oma | Kehän etäisyys elementistä |

### Muut

| Muuttuja | Oletus | Vaikutus |
|---|---|---|
| `--ptv-section-gap` | `1.5em` | Osioiden väli |
| `--ptv-hours-exceptional-color` | `#b00020` | Poikkeavan palveluajan otsikon väri |
| `--ptv-updated-size` | `0.85em` | Päivityspäivän koko |
| `--ptv-updated-color` | sama kuin himmeä teksti | Päivityspäivän väri |

## Synkronointi

Synkronointi on tilakone, joka jatkuu WP-Cronissa, jos se ei ehdi valmistua yhdellä pyynnöllä. Työ tehdään erissä: erä aloittaa rajapintapyyntöjä enintään 60 sekunnin ajan (painikkeella käynnistetty ajo 20 sekuntia), tallentaa tilansa ja ajastaa jatkon. Kesken oleva pyyntö saa vielä valmistua. Vain yksi työntekijä kerrallaan käsittelee ajoa. Peruutus tai `wp ptv sync --force` käynnissä olevan erän aikana pysäyttää erän ennen seuraavaa pyyntöä, eikä erä tallenna tilaansa peruutuksen tai uuden ajon päälle.

```mermaid
stateDiagram-v2
    [*] --> services: start(mode)
    services --> connections
    connections --> channels
    channels --> gds
    gds --> organizations
    organizations --> codes
    codes --> archived: inkrementaalinen
    codes --> translate: täysi
    archived --> translate
    translate --> cleanup: täysi
    translate --> [*]: inkrementaalinen
    cleanup --> [*]

    state "services: palvelut organisaatioittain" as services
    state "connections: liitokset 20 palvelun erissä" as connections
    state "channels: kanavat, ensin oman organisaation haku, sitten yksittäin" as channels
    state "gds: pohjakuvaukset" as gds
    state "organizations: palveluissa mainittujen organisaatioiden nimet" as organizations
    state "codes: koodistot eli kielten, kuntien, alueiden ja postitoimipaikkojen nimet" as codes
    state "archived: arkistoidun sisällön poisto" as archived
    state "translate: puuttuvien kieliversioiden konekäännös" as translate
    state "cleanup: poistetaan sisältö, jota PTV ei enää palauttanut" as cleanup
```

Kaksi ajotapaa (perustelut tiedostossa [docs/adr/0002](docs/adr/0002-incremental-sync-with-weekly-full-sync.md)):

| | Inkrementaalinen | Täysi |
|---|---|---|
| Ajastus | klo 6, 9, 12, 15 ja 18 palvelimen cronilla (WP-Cronilla kahdesti vuorokaudessa) | kerran viikossa ja aina painikkeesta tai `wp ptv sync` |
| Haku | vain edellisen onnistuneen ajon jälkeen julkaistu tai arkistoitu sisältö (aikaleima miinus tunti) | kaikki |
| Liitokset | edellisen ajon jälkeen julkaistut lisätään tai korvataan ja arkistoidut poistetaan. Ajossa muuttuneen palvelun liitokset haetaan kokonaan. Jos edellisestä ajosta on yli vuorokausi, kaikkien palvelujen liitokset haetaan kokonaan | kaikki |
| Koodistot | vain ne, joita ei ole vielä ladattu | kaikki |
| Poistot | `archived`-päätepisteistä | kaikki, mitä ajo ei nähnyt |
| Pyyntöjä kuntakokoiselle organisaatiolle | noin 8 | noin 90, joista noin 60 on koodistojen sivuja |

Kummankin ajon sivutetut haut lukevat PTV:n sisällön sellaisena kuin se oli kaksi minuuttia ennen ajon alkua (`snapshotAtTimestamp`). Näin kesken ajon julkaistu tai arkistoitu sisältö ei sotke sivutusta. PTV hyväksyy vain vähintään minuutin ikäisen hetken, joten kahden viimeisen minuutin aikana julkaistu sisältö tulee mukaan vasta seuraavassa ajossa. Lokin aloitusrivi kertoo hetken (`snapshot`).

Koodistoja on viisi: kielet, kunnat, maakunnat, hyvinvointialueet ja postinumerot. Niillä lohko näyttää koodin sijasta nimen, esimerkiksi ”Säkylä” eikä ”783”. Postinumeroita on noin 5 100, ja rajapinta antaa sata riviä kerralla, joten koodistot ovat täyden ajon suurin osa. Jos koodiston haku epäonnistuu, ajo jatkuu, aiemmin ladattu koodisto pysyy käytössä ja loki kertoo virheen. Puuttuvan koodiston hakee seuraava ajo, myös inkrementaalinen.

Jos täyttä ajoa ei ole koskaan tehty, inkrementaalinen ajo muuttuu täydeksi. Jos ajo epäonnistuu (esimerkiksi avain on vanhentunut), vanha paikallinen sisältö pysyy käytössä, mitään ei poisteta ja ylläpitäjä saa sähköpostin.

Palvelimen cron Seravolla on vaihtoehto WP-Cronille:

```
0 6,9,12,15,18 * * * /usr/local/bin/wp ptv sync --incremental >> /data/log/ptv-cron.log 2>&1
0 3 * * 0   /usr/local/bin/wp ptv sync >> /data/log/ptv-cron.log 2>&1
```

Kun ajot tulevat palvelimen cronista, kytke asetus "Synkronointi käytössä" pois, jotta WP-Cron ei aja samoja ajoja rinnalla. Cron käyttää palvelimen aikavyöhykettä.

## Kielet ja konekäännös

PTV sisältää kieliversioita suomeksi, ruotsiksi, englanniksi ja saamen kielillä. Käytännössä kuntien sisältö on usein vain suomeksi. Lohko valitsee kielen sivun mukaan ja täydentää puuttuvat versiot konekäännöksellä, jos Polylang Pron DeepL on käytössä.

```mermaid
flowchart TD
    A["Sivun kieli<br>Polylang tai sivuston lokaali"] --> B{"PTV:n oma<br>kieliversio?"}
    B -- kyllä --> C["Näytä PTV:n versio"]
    B -- ei --> D{"Konekäännös<br>tallennettu?"}
    D -- kyllä --> E["Näytä konekäännös<br>+ huomautus lukijalle"]
    D -- ei --> F["Varakieli:<br>sivuston oletuskieli, sitten suomi"]
```

Konekäännös tehdään synkronoinnin `translate`-vaiheessa (perustelut tiedostossa [docs/adr/0003](docs/adr/0003-machine-translation-via-polylang-pro.md)):

- Lisäosa käyttää Polylang Pron aktiivista konekäännöspalvelua ja sen DeepL-avainta. Omaa avainta ei tarvita.
- Vain muuttuneet tekstit lähetetään. Jokaisesta kentästä tallennetaan lähdetekstin tiiviste.
- PTV:n oma kieliversio voittaa aina konekäännöksen. Silloinkin käännetään ne palveluaikojen otsikot ja muut kielikartat, joista kieli puuttuu, sekä liitokset, joilla ei ole omaa versiota kielellä.
- Oletuksena käännetään vain julkaistuissa, yksityisissä tai ajastetuissa sisällöissä (julkiset sisältötyypit, synkronoidut mallit mukaan lukien) olevien `ptv/service`-lohkojen palvelut kanavineen ja pohjakuvauksineen. Luonnokset, tarkistusta odottavat sisällöt ja piilotetut sisältötyypit, kuten tallennetut lomakeviestit, eivät kuluta kiintiötä, koska niihin päätyy kirjoittajien ja anonyymien syötettä. Asetuksella voi kääntää kaikki.
- Merkkibudjetti per ajo (oletus 50 000) rajoittaa DeepL-kiintiön kulutusta. Budjetti tarkistetaan ennen jokaista lähetystä, myös käyttöliittymän otsikoiden.
- Käännettävät kentät: palvelun, pohjakuvauksen ja kanavien tekstit, puhelinnumeroiden ja linkkien lisätiedot, palveluaikojen otsikot ja lisätiedot, osoitteiden lisätiedot, liitosten omat tekstit sekä käyttöliittymän otsikot (kerran per kieli). Osoitteita, numeroita ja URL-osoitteita ei käännetä.
- Markdown-kentät muunnetaan HTML:ksi ennen käännöstä, ja tallennettu käännös on HTML, joka suodatetaan `wp_kses`-sallittujen tagien läpi.

Konekäännetyn palvelun alussa näytetään huomautus lukijan kielellä. Sen voi piilottaa:

```php
add_filter( 'ptv_show_machine_translation_notice', '__return_false' );
```

Ennen kuin konekäännös otetaan käyttöön sivustolla, kannattaa katsoa, mitä jonossa on, ja rajata ensimmäinen ajo:

```bash
wp ptv translate --dry-run
wp ptv translate 4d863dd1-74ab-4133-ab79-18922535c533 --lang=uk --budget=20000
wp ptv status   # näyttää DeepL-kiintiön käytön
```

## Ylläpito ja valvonta

**Asetussivu** (PTV > Asetukset ja synkronointi) näyttää synkronoinnin tilan, viimeisimmän onnistuneen ajon, paikallisen sisällön määrät, koodistojen lataushetken, seuraavat ajastukset, DeepL-kiintiön ja viimeisimmän ajon lokin.

**Vikailmoitukset**: jokaisesta epäonnistuneesta ajosta lähtee sähköposti sivuston ylläpitäjälle (tai asetuksissa annettuun osoitteeseen) ja toinen viesti, kun synkronointi onnistuu taas. Ylläpidossa näkyy pysyvä varoitus, kunnes ajo onnistuu, ja varoitus, jos viimeisin onnistunut ajo on yli kahden vuorokauden takana.

**Lokitiedosto**: yksi rivi per tapahtuma UTC-aikaleimalla, ajon tunnuksella ja tilalla.

| Ympäristö | Sijainti |
|---|---|
| Seravo | `/data/log/ptv-sync.log` (Seravo rotatoi hakemiston lokit) |
| Muu | PHP:n `error_log` |
| Pakotettu | `define( 'PTV_LOG_FILE', '/polku/ptv-sync.log' );` wp-config.php:ssä, tyhjä merkkijono tarkoittaa vain error_logia |

```
2026-10-31T10:29:13Z Translated type=ptv_gd target=uk strings=1 chars=28 total=1378
2026-10-31T10:29:13Z Incremental sync finished: 0 services, 205 connections, 0 channels, ... run=20261031122815-nuArlA mode=incremental
```

Lokin voi lukea komennolla `wp ptv log --lines=100` tai Seravolla `tail -f /data/log/ptv-sync.log`.

**Päivitykset**: lisäosa hakee päivitykset tämän repon GitHub-julkaisuista. Uusi versio näkyy WordPressin Päivitykset-sivulla samalla tavalla kuin muidenkin lisäosien päivitykset, ja sen voi asentaa sieltä. Lisäosa kysyy uusinta julkaisua GitHubin rajapinnasta silloin, kun WordPress tarkistaa päivitykset, ja pitää vastauksen muistissa tunnin. Päivitykset-sivun ”Tarkista uudelleen” tyhjentää muistin heti. Lisäosa asentaa vain päivityksen, jonka zip on allekirjoitettu ylläpitäjän avaimella (ks. Uuden version julkaisu).

## Viite

### WP-CLI

| Komento | Tarkoitus |
|---|---|
| `wp ptv sync [--incremental] [--force]` | Aja synkronointi loppuun ja tulosta loki. Oletus on täysi ajo. |
| `wp ptv status` | Tila, viimeisimmät ajot, paikallinen sisältö, koodistojen lataushetki, ajastukset, DeepL-kiintiö |
| `wp ptv ping` | Testaa rajapintayhteys ja avain |
| `wp ptv translate [<service-id>] [--lang=uk,en] [--budget=<merkit>] [--dry-run] [--reset]` | Konekäännä yksi palvelu tai kaikki laajuuden mukaiset. `--reset` tyhjentää tallennetut käännökset ensin, jolloin kaikki tekstit lähetetään uudestaan. |
| `wp ptv clear-translations [<service-id>] [--lang=uk] [--all]` | Poista tallennetut konekäännökset; seuraava synkronointi tai `translate` kääntää ne uudelleen |
| `wp ptv log [--lines=<n>]` | Lokitiedoston viimeiset rivit |
| `wp ptv codes` | Lataa koodistot (kielet, kunnat, maakunnat, hyvinvointialueet, postinumerot) heti. Synkronointi hakee ne muutenkin, joten komentoa tarvitaan vain, kun koodistot halutaan päivittää odottamatta seuraavaa ajoa. |

### Vakiot (wp-config.php)

| Vakio | Tarkoitus |
|---|---|
| `PTV_API_KEY` | API-avain. Ohittaa asetussivun avaimen. |
| `PTV_API_BASE_URL` | Rajapinnan osoite. Ohittaa ympäristövalinnan. |
| `PTV_LOG_FILE` | Lokitiedoston polku, tyhjä = vain error_log |

### Koukut

| Koukku | Tyyppi | Tarkoitus |
|---|---|---|
| `ptv_show_machine_translation_notice` | filter (bool, $service, $lang) | Piilota konekäännöshuomautus |
| `ptv_log_file` | filter (string) | Muuta lokitiedoston polkua |
| `ptv_sync_finished` | action ($state) | Ajetaan onnistuneen synkronoinnin jälkeen |

### Tietokanta

| Kohde | Sisältö |
|---|---|
| Sisältötyypit `ptv_service`, `ptv_channel`, `ptv_gd` | Yksi julkaisu per PTV content id. Otsikko on suomenkielinen nimi, slug on content id. |
| Meta `_ptv_data` | Rajapinnan vastaus JSON-muodossa |
| Meta `_ptv_connections` | Palvelun liitokset (vain `ptv_service`) |
| Meta `_ptv_mt` | Konekäännökset kielittäin: kentät, sisäkkäiset tekstit, kielikartat, liitokset ja lähdetekstien tiivisteet |
| Optio `ptv_settings` | Asetukset |
| Optiot `ptv_sync_state`, `ptv_last_sync`, `ptv_sync_failing` | Synkronoinnin tila, viimeisin onnistunut ajo, vikatila |
| Optiot `ptv_labels_<kieli>`, `ptv_codes` | Käännetyt käyttöliittymätekstit, koodistot ja organisaatioiden nimet |

Lisäosan poisto (uninstall) poistaa kaikki yllä olevat.

### Rajapinnan erityispiirteet

Nämä poikkeavat PTV:n dokumentaatiosta ja on todettu tuotantoympäristössä:

- Listasuodattimet (`serviceContentIds`, `organizationContentIds`) pitää lähettää toistettuina parametreina, ei pilkulla erotettuina. Yli 20 tunnusta yhdessä pyynnössä palauttaa virheen 400.
- V12:n `contentId` on sama kuin V11:n id.
- Puhelinnumeroiden `dialCode` tulee ilman plusmerkkiä.
- Muotoillut tekstikentät ovat Markdownia ilman kuvia ja linkkejä.

Rajapinnan dokumentaatio: https://docs.palvelutietovaranto.trn.suomi.fi/api-documentation/v12/ (OpenAPI-määrittely osoitteessa `./openapi.json`). Kopio määrittelystä on repossa tiedostona `docs/openapi-v12.json` (ladattu 31.10.2026). Rajapintaversio 11 poistuu käytöstä huhtikuussa 2027.

## Kehitys

```bash
npm install
npm run build        # tai npm run start
php tests/run.php    # PHP-testit ilman riippuvuuksia
composer lint        # PHPCS, vaatii komennon composer install
```

GitHub Actions ajaa testit PHP-versioilla 8.4 ja 8.5 sekä PHPCS-tarkistuksen jokaisesta `main`-haaran muutoksesta ja pull requestista. Se rakentaa myös asennettavan zip-paketin, jonka voi ladata ajon artifaktina. Dependabot ehdottaa npm-, Composer- ja GitHub Actions -riippuvuuksien päivityksiä viikoittain, aikaisintaan kaksi päivää version julkaisun jälkeen.

Hakemistorakenne:

```
circleone-ptv.php          lisäosan käynnistys ja lohkojen rekisteröinti
includes/
  class-ptv-api-client.php rajapintakutsut
  class-ptv-sync.php       synkronoinnin tilakone
  enum-ptv-sync-step.php   synkronoinnin vaiheet ja niiden järjestys
  enum-ptv-sync-mode.php   täysi tai inkrementaalinen ajo
  enum-ptv-channel-type.php  asiointikanavien tyypit ja oletusjärjestys
  class-ptv-store.php      paikallinen kopio (sisältötyypit ja meta)
  class-ptv-translator.php konekäännös Polylang Pron kautta
  class-ptv-renderer.php   palvelun renderöinti HTML:ksi
  class-ptv-channel-renderer.php  kanavakortti: yhteystiedot, osoitteet, palveluajat, lomakkeet
  class-ptv-html.php       yhteiset HTML-apurit (linkit, muotoiltu teksti)
  class-ptv-phone.php      suomalaisten puhelinnumeroiden ryhmittely
  class-ptv-codes.php      koodistot ja organisaatioiden nimet
  class-ptv-hours.php      palveluaikojen muotoilu
  class-ptv-markdown.php   PTV:n Markdown-kenttien renderöinti
  class-ptv-lang.php       kielen valinta ja käyttöliittymätekstit
  class-ptv-admin.php      asetussivu
  class-ptv-cli.php        WP-CLI-komennot
  class-ptv-logger.php     lokitiedosto
  class-ptv-updater.php    päivitysten haku GitHub-julkaisuista ja allekirjoituksen tarkistus
src/service/               lohkon lähdekoodi (block.json, edit.js, render.php)
tests/                     PHP-testit ja WordPress-stubit
bin/sign-release.sh        julkaisun allekirjoitus ja julkaisu (ks. Uuden version julkaisu)
docs/adr/                  arkkitehtuuripäätökset
GLOSSARY.md                sanasto
```

Kehityssivusto on Local-sovelluksen sivusto **WordPress Lisäosat** (`http://wordpress-lisosat.local`). Lisäosa on symlinkattu sen `wp-content/plugins`-hakemistoon, ja WP-CLI ajetaan Localin binääreillä: `scripts/local-wp.sh ptv status`.

Päätökset kirjataan ADR-tiedostoihin hakemistoon `docs/adr/`, ja sanasto on tiedostossa `GLOSSARY.md`. Molemmat syntyvät suunnittelukeskusteluissa (`/grill-with-docs`).

### Uuden version julkaisu

1. Vaihda versionumero viiteen paikkaan: `circleone-ptv.php` (rivi `Version` ja vakio `CIRCLEONE_PTV_VERSION`), `readme.txt` (rivi `Stable tag`), `package.json` ja `src/service/block.json`.
2. Kirjaa muutokset `readme.txt`-tiedoston Changelog-osioon uuden version otsikon alle. Niistä tulee julkaisun kuvaus.
3. Tee commit ja työnnä versiotagi:

```bash
git tag v0.2.0
git push origin main v0.2.0
```

4. Kun Release-työnkulku on valmis, allekirjoita ja julkaise:

```bash
bin/sign-release.sh v0.2.0
```

Tagi käynnistää julkaisun. Työnkulku tarkistaa, että tagi on `main`-haarassa ja vastaa kaikkia viittä versionumeroa, ajaa testit, rakentaa lohkon ja zip-paketin ja tekee niistä GitHub-julkaisun luonnoksen. Luonnosta ei tarjota sivustoille.

Skripti tarkistaa, että julkaisu on luonnos ja että tagi on sama kuin GitHubiin työnnetty tagi `main`-haarassa. Se purkaa tagin tiedostot väliaikaiseen hakemistoon ja rakentaa zipin siellä samoin kuin työnkulku (`npm ci --ignore-scripts`, `npm run build`, `npm run plugin-zip`). Käännös ajetaan puhtaassa ympäristössä väliaikaisella kotihakemistolla, joten riippuvuuksien koodi ei pääse allekirjoitusavaimeen eikä tunnuksiin. Repon omaa `node_modules`- tai `build/`-hakemistoa ei käytetä. Luonnoksen zipin kaikkien tiedostojen pitää olla tavu tavulta samat kuin omalla koneella rakennetun, myös `build/`-hakemiston käännetyn lohkon. Muuten skripti luettelee erot eikä allekirjoita. Skripti allekirjoittaa oman zipinsä samalla avaimella, jolla git allekirjoittaa commitit, tarkistaa allekirjoituksen tagin omalla `Ptv_Updater`-luokalla, korvaa luonnoksen zipin omallaan, liittää allekirjoituksen ja julkaisee julkaisun. Allekirjoitus kertoo siis, että ylläpitäjän koneella tagista rakennettu zip on sama kuin työnkulun rakentama. Asennetut lisäosat löytävät uuden version seuraavassa päivitystarkistuksessa. Julkaisun jälkeen skripti poistaa kolmea uusinta vanhemmat julkaisut. Niiden tagit säilyvät.

Lisäosa asentaa päivityksen vain, jos zipin allekirjoitus on tehty juuri tälle lisäosalle ja tälle julkaisulle avaimella, jonka julkinen osa on `Ptv_Updater::RELEASE_KEYS`-listassa. Vanhan version zipiä ei voi liittää uuteen julkaisuun, eikä toisen lisäosan allekirjoitus kelpaa, vaikka avain on sama. Allekirjoitus tarkistetaan ladatusta zipistä ennen asennusta. Päivityksen latausosoite on muotoa `circleone-signed:…`, jota vain lisäosan oma tarkistus osaa ladata: jos lisäosa ei ole asennushetkellä käytössä, päivitys epäonnistuu eikä asennu tarkistamatta. Pelkkä kirjoitusoikeus repoon ei siis riitä päivityksen julkaisemiseen sivustoille. Julkaistua julkaisua ei voi allekirjoittaa uudelleen, joten epäonnistunut julkaisu tehdään uudella versionumerolla.

Julkaisun liitteenä on myös ohjelmistoluettelo (SBOM) kahdessa muodossa: `sbom-cyclonedx.json` (CycloneDX) ja `sbom-spdx.json` (SPDX). Ne tehdään npm:n omalla `npm sbom` -komennolla lukitustiedostosta, joten ne kattavat lohkon käännöstyökalut ja niiden riippuvuudet. Lisäosan PHP-koodi ei lataa mitään ulkopuolisia kirjastoja.

## Vianetsintä

| Oire | Syy ja korjaus |
|---|---|
| Asetussivu: "API-avain hylättiin: ... issued for this environment: customer test" | Avain on tuotannon avain, mutta ympäristöksi on valittu asiakastesti (tai päinvastoin). Vaihda ympäristö tai tilaa oikea avain. |
| Synkronointi ei käynnisty automaattisesti | WP-Cron ei aja. Tarkista `wp cron event list` tai siirry palvelimen croniin. |
| Lohkon hakukenttä ei löydä palveluja | Synkronointia ei ole ajettu, tai se on epäonnistunut. Katso asetussivun loki tai `wp ptv status`. |
| Sivulla "Palvelua ei löydy" | Palvelu on arkistoitu PTV:ssä tai poistettu paikallisesta kopiosta. Valitse toinen palvelu. |
| Konekäännös ei toimi | Polylang Pron konekäännös ei ole päällä tai DeepL-avain puuttuu Polylangin asetuksista. Asetussivu näyttää tilan. |
| DeepL-kiintiö kuluu liikaa | Pienennä merkkibudjettia, rajaa laajuus lohkoissa käytettyihin palveluihin ja katso `wp ptv translate --dry-run` ennen ajoa. |
| Palvelukielet tai saatavuusalue puuttuvat lohkosta, tai osoitteissa ei näy postitoimipaikkaa | Koodistoja ei ole ladattu tai niiden haku on epäonnistunut. Asetussivun rivi Koodistot ja `wp ptv status` kertovat tilan. Seuraava synkronointi hakee puuttuvat koodistot, ja `wp ptv codes` hakee ne heti. |

## Lisenssi

Lisäosa on vapaa ohjelmisto, ja sen lisenssi on GNU General Public License, versio 2 tai uudempi (GPL-2.0-or-later), sama kuin WordPressin. Lisäosaa saa käyttää, muokata ja jakaa edelleen lisenssin ehdoin, myös tuotantokäytössä. Katso [LICENSE](LICENSE).

Copyright © 2026 CircleOne / Teemu Jönkkäri.
