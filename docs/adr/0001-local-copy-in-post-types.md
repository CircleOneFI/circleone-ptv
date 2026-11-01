# PTV-sisältö tallennetaan paikalliseksi kopioksi piilotettuihin sisältötyyppeihin

Lohkot eivät kutsu PTV:n rajapintaa sivun latauksessa, vaan synkronointi tallentaa palvelut, asiointikanavat ja pohjakuvaukset piilotettuihin sisältötyyppeihin (`ptv_service`, `ptv_channel`, `ptv_gd`) JSON-metana. Vaihtoehtoina olivat transient-välimuisti suorien rajapintakutsujen päällä ja oma tietokantataulu. Valitsimme sisältötyypit, koska sivusto toimii myös PTV:n ollessa alhaalla, editorin palveluhaku saa WordPressin REST-rajapinnan ja hakutoiminnon ilmaiseksi, API-avainta ei tarvita renderöinnissä, eikä lisäosa tarvitse omaa skeemaa tai migraatioita. Myös ACF Pron kenttiä harkittiin (2026-11-01), mutta PTV:n syvä ja muuttuva rakenne vaatisi sisäkkäisiä repeater-kenttiä ja satoja meta-rivejä palvelua kohden, data on vain luku -tilassa joten ACF:n muokkausnäkymästä ei olisi hyötyä, ja lisäosa tulisi riippuvaiseksi kaupallisesta lisäosasta.

## Consequences

- Renderöinti on nopeaa ja deterministista, mutta sisältö on korkeintaan synkronointivälin verran vanhaa.
- Postitaulu kasvaa noin 200 rivillä kuntakokoista organisaatiota kohden. Tämä on hyväksyttävää.
