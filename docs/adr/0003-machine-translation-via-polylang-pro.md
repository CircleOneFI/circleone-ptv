# Puuttuvat kieliversiot konekäännetään Polylang Pron DeepL-asiakkaalla synkronoinnin yhteydessä

PTV-sisältö on käytännössä vain suomeksi, mutta kuntasivustot tarvitsevat sen myös englanniksi ja ukrainaksi, joita PTV ei tue lainkaan. Lisäosa ei käytä omaa DeepL-avainta vaan kutsuu Polylang Pron (3.6+) aktiivista konekäännöspalvelua (`Machine_Translation\Factory`), jolloin avain, laskutus ja muodollisuusasetus ovat yhdessä paikassa. Käännös tehdään synkronoinnissa vain muuttuneille lähdeteksteille (välimuisti lähdetekstin tiivisteen ja kohdekielen mukaan) ja vain kielille, joille PTV:ssä ei ole ihmisen tekemää versiota; PTV:n oma kieliversio voittaa aina konekäännöksen. Ilman Polylang Prota tai konekäännöksen ollessa pois päältä lisäosa näyttää varakielen eikä käännä mitään.

## Consequences

- Monikielisyys tuotannossa edellyttää Polylang Pro -lisenssiä ja DeepL-avainta.
- Konekäännetty sisältö merkitään lukijalle; merkinnän voi piilottaa suodattimella.
- Osoitteita, puhelinnumeroita, sähköposteja ja URL-osoitteita ei käännetä.
