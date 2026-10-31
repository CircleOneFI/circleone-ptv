# Inkrementaalinen synkronointi kahdesti vuorokaudessa, täysi synkronointi kerran viikossa

PTV:n ohje suosittelee hakemaan vain muuttuneet tiedot, ja PTV-sisältö muuttuu harvoin, joten ajastettu synkronointi hakee `publishedAtOrAfter`-suodattimella vain edellisen onnistuneen ajon jälkeen julkaistut palvelut, liitokset ja oman organisaation kanavat sekä `archived`-päätepisteistä poistot. Aikaleimana käytetään edellisen onnistuneen ajon alkuhetkeä miinus yksi tunti, koska rajapinnan inklusiivisuutta ei ole dokumentoitu; upsert on idempotentti, joten tuplahaku on harmiton. Inkrementaalinen haku ei näe toisen organisaation omistaman kanavan muutoksia eikä liitoksen poistoa ilman arkistointia, joten kerran viikossa ajetaan täysi synkronointi, ja "Synkronoi nyt" tekee aina täyden ajon.

## Consequences

- Tyypillinen ajo on noin viisi pyyntöä kuntakokoista organisaatiota kohden, täysi ajo noin 30.
- Toisen organisaation kanavan muutos voi näkyä vasta viikon viiveellä.
