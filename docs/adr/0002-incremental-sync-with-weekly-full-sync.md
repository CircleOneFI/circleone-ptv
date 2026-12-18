# Inkrementaalinen synkronointi viidesti päivässä, täysi synkronointi kerran viikossa

PTV:n ohje suosittelee hakemaan vain muuttuneet tiedot, ja PTV-sisältö muuttuu harvoin, joten ajastettu synkronointi hakee `publishedAtOrAfter`-suodattimella vain edellisen onnistuneen ajon jälkeen julkaistut palvelut, liitokset ja oman organisaation kanavat sekä `archived`-päätepisteistä poistot. Aikaleimana käytetään edellisen onnistuneen ajon alkuhetkeä miinus yksi tunti, koska rajapinnan inklusiivisuutta ei ole dokumentoitu; upsert on idempotentti, joten tuplahaku on harmiton. Inkrementaalinen haku ei näe toisen organisaation omistaman kanavan muutoksia eikä liitoksen poistoa ilman arkistointia, joten kerran viikossa ajetaan täysi synkronointi, ja "Synkronoi nyt" tekee aina täyden ajon.

Inkrementaalinen ajo on niin kevyt, että se ajetaan virka-aikana kolmen tunnin välein, klo 6, 9, 12, 15 ja 18, jotta PTV:hen tehdyt muutokset näkyvät sivustolla saman päivän aikana. WP-Cron osaa vain välejä, ei kellonaikoja, joten kellonajat tulevat palvelimen cronista (`wp ptv sync --incremental`, täysi ajo sunnuntaisin klo 3 komennolla `wp ptv sync`). Silloin asetus "Synkronointi käytössä" kytketään pois, jotta lisäosan oma WP-Cron-ajastus (inkrementaalinen `twicedaily`, täysi `weekly`) ei aja samoja ajoja rinnalla. Ilman palvelimen cronia lisäosa toimii WP-Cronilla kahdesti päivässä.

Sivutetut haut lähettävät koko ajon ajan saman `snapshotAtTimestamp`-arvon: ajon alkuhetki miinus kaksi minuuttia (lisätty 18.12.2026). PTV palauttaa silloin sisällön sellaisena kuin se oli tuolla hetkellä, joten kesken ajon julkaistu tai arkistoitu sisältö ei tuota kaksoiskappaleita eikä pudota kohteita sivujen väliin. PTV nimesi parametrin kiertotieksi sivutuksen ongelmaan ja hylkää alle 60 sekunnin ikäisen hetken. Toinen minuutti on varaa palvelimen kellon erolle. Arkistohaut eivät tue parametria.

## Consequences

- Tyypillinen ajo on noin viisi pyyntöä kuntakokoista organisaatiota kohden, täysi ajo noin 30, joten viisi ajoa päivässä on PTV:lle vähän.
- Aikaleima lasketaan edellisen onnistuneen ajon alusta, joten väliin jäänyt tai epäonnistunut ajo ei jätä aukkoa: seuraava ajo hakee myös sen osuuden.
- Konekäännös ei kuluta lisää, kun mikään ei muutu, koska vain muuttuneet tekstit lähetetään DeepL:lle. Merkkibudjetti on kuitenkin ajokohtainen, joten päivän yläraja on viisi kertaa ajon budjetti (oletuksella 250 000 merkkiä). Budjettia lasketaan, jos yläraja halutaan pitää ennallaan.
- Ajastus on palvelimen cronissa, ei lisäosassa: ylläpidon sivulla näkyvä seuraava ajastettu ajo kertoo WP-Cronista, ei palvelimen cronista.
- Toisen organisaation kanavan muutos voi näkyä vasta viikon viiveellä.
- Kahden viimeisen minuutin aikana ennen ajoa julkaistu sisältö jää tilannekuvan ulkopuolelle ja tulee mukaan seuraavassa ajossa. Aukkoa ei jää, koska seuraavan inkrementaalisen ajon aikaleima on tuntia aiempi kuin tämän ajon alku. Jos palvelimen kello on yli minuutin edellä, PTV hylkää haut ja ajo epäonnistuu virheilmoitukseen, jossa PTV kertoo sallitun hetken.
