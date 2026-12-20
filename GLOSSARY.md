# CircleOne PTV-palvelut

WordPress-lisäosa, joka tuo Suomi.fi-palvelutietovarannon (PTV) palvelutiedot organisaation omalle sivustolle. Sanasto noudattaa PTV:n virallisia suomenkielisiä termejä; koodissa ja rajapinnassa käytetään PTV:n englanninkielisiä nimiä, jotka on merkitty kunkin termin perään.

## PTV:n sisältötyypit

**Palvelu** (`Service`):
Organisaation tarjoama palvelu, jolla on yksi päävastuuorganisaatio ja vähintään yksi asiointikanava. Kolme alatyyppiä: palvelu, lupa tai muu velvoite, ammattipätevyys.
_Avoid_: tuote, palvelukuvaus

**Asiointikanava** (`ServiceChannel`):
Paikka tai tapa, jossa asiakas saa palvelun. Viisi tyyppiä: palvelupaikka, verkkoasiointi, verkkosivu, puhelinasiointi, tulostettava lomake.
_Avoid_: kanava yksinään, toimipiste

**Palvelupaikka** (`ServiceLocation`):
Asiointikanava, jolla on fyysinen käyntiosoite, esimerkiksi päiväkoti tai kirjasto.
_Avoid_: toimipiste, toimipaikka, palvelupiste

**Liitos** (`Connection`):
Palvelun ja asiointikanavan välinen kytkentä. Voi sisältää kanavakohtaisia lisätietoja (palveluajat, yhteystiedot, maksullisuus), jotka korvaavat kanavan omat tiedot kyseisen palvelun yhteydessä.
_Avoid_: yhteys, linkitys

**Pohjakuvaus** (`GeneralDescription`):
DVV:n ylläpitämä mallipohja, jonka tekstit ja luokittelut palvelu täydentää omillaan. Palvelu viittaa korkeintaan yhteen pohjakuvaukseen.
_Avoid_: mallikuvaus, yleiskuvaus

**Organisaatio** (`Organization`):
Palvelun vastuu- tai tuottajaorganisaatio ja asiointikanavan omistaja. Tunnistetaan content id:llä.

**Palveluaika** (`ServiceHours`):
Asiointikanavan tai liitoksen aukioloaikatieto. Seitsemän tyyppiä: viikoittainen toistaiseksi, viikoittainen aikavälillä, jatkuva aina voimassa, jatkuva viikonpäivinä, jatkuva aikavälillä, poikkeava aikaväli, juhlapyhät.
_Avoid_: aukioloaika (PTV käyttää palveluaikaa myös puhelinasioinnille)

**Kieliversio** (`languageVersion`):
PTV-sisällön yhden kielen tekstikentät. PTV:n kielet ovat suomi, ruotsi, englanti, pohjoissaame, inarinsaame ja koltansaame.
_Avoid_: käännös (PTV:n kieliversio on ihmisen kirjoittama, ei käännös)

**Content id**:
PTV-sisällön pysyvä UUID-tunniste, sama rajapintaversioissa 11 ja 12.
_Avoid_: id, guid

## Lisäosan käsitteet

**Synkronointi**:
Ajo, joka hakee organisaation julkaistut palvelut, liitokset, asiointikanavat ja pohjakuvaukset sekä palveluissa mainittujen organisaatioiden nimet PTV:stä paikalliseen kopioon. Joko täysi tai inkrementaalinen.
_Avoid_: päivitys, importti

**Täysi synkronointi**:
Synkronointi, joka hakee koko aineiston ja poistaa paikallisesta kopiosta sisällön, jota PTV ei enää palauta.

**Inkrementaalinen synkronointi**:
Synkronointi, joka hakee vain edellisen onnistuneen ajon jälkeen julkaistun tai arkistoidun sisällön.
_Avoid_: osittainen päivitys, delta

**Paikallinen kopio**:
Sivuston tietokantaan tallennettu PTV-sisältö, josta lohkot renderöidään ilman rajapintakutsuja.
_Avoid_: välimuisti, cache

**Koodisto**:
PTV:n luettelo, joka antaa koodille nimen. Lisäosa käyttää viittä koodistoa: kielet, kunnat, maakunnat, hyvinvointialueet ja postinumerot. Synkronointi tallentaa ne paikalliseen kopioon, ja lohko näyttää lukijalle nimen, ei koskaan koodia.
_Avoid_: koodilista, luokitus

**Palvelulohko** (`ptv/service`):
Gutenberg-lohko, joka näyttää yhden palvelun tiedot asiointikanavineen sisällöntuottajan valitsemalla sivulla.

**Kanavakortti**:
Palvelulohkon osa, joka näyttää yhden asiointikanavan sen liitoksen kautta: nimi, yhteystiedot, osoitteet, palveluajat, lomakkeet ja maksullisuus. Palvelupaikat näytetään oletuksena haitarina.
_Avoid_: kanavalaatikko, kanavan tiedot

**Konekäännös**:
Lisäosan DeepL:llä tuottama kieliversio Polylangin kielelle, jolle PTV:ssä ei ole kieliversiota. Merkitään lukijalle.
_Avoid_: automaattikäännös, DeepL-käännös

**Varakieli**:
Kieli, jonka sisältö näytetään, kun sivun kielelle ei ole kieliversiota eikä konekäännöstä. Järjestys: sivun kieli, sivuston oletuskieli, suomi.
_Avoid_: fallback
