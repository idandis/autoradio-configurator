# Post-importazione — 8 dicembre 2026

Carica il contenuto di `output/post-import-2026-12-08/aruba-post-import.zip` nella cartella Laravel su Aruba, mantenendo i percorsi. Sono esattamente **33 file**: 12 cataloghi traduzioni, un catalogo generazioni auto, un comando PHP e 19 immagini WEBP.

- `resources/data/screen-titles-it.json`
- `resources/data/screen-titles-en.json`
- `resources/data/screen-descriptions-it.json`
- `resources/data/screen-descriptions-en.json`
- `resources/data/camera-titles-it.json`
- `resources/data/camera-titles-en.json`
- `resources/data/camera-descriptions-it.json`
- `resources/data/camera-descriptions-en.json`
- `resources/data/speaker-titles-it.json`
- `resources/data/speaker-titles-en.json`
- `resources/data/speaker-descriptions-it.json`
- `resources/data/speaker-descriptions-en.json`
- `resources/data/vehicle-image-generations.json`
- `app/Console/Commands/TranslateConfiguratorProductDescriptions.php`
- `public/images/vehicles-dark/toyota-celica-2000-2005.webp`
- `public/images/vehicles-dark/bmw-serie-3-1993-1999.webp`
- `public/images/vehicles-dark/bmw-serie-8-1993-1999.webp`
- `public/images/vehicles-dark/bmw-serie-z-1993-1999.webp`
- `public/images/vehicles-dark/ford-fusion-2005-2011.webp`
- `public/images/vehicles-dark/ford-c-max-2005-2011.webp`
- `public/images/vehicles-dark/ford-transit-connect-2005-2011.webp`
- `public/images/vehicles-dark/seat-altea-2004-2015.webp`
- `public/images/vehicles-dark/ford-focus-2-2005-2011.webp`
- `public/images/vehicles-dark/ford-galaxy-2005-2011.webp`
- `public/images/vehicles-dark/seat-toledo-2004-2015.webp`
- `public/images/vehicles-dark/ford-mondeo-2007-2011.webp`
- `public/images/vehicles-dark/ford-galaxy-2005-2006.webp`
- `public/images/vehicles-dark/seat-toledo-2012-2015.webp`
- `public/images/vehicles-dark/ford-c-max-2010-2011.webp`
- `public/images/vehicles-dark/ford-tourneo-connect-2013-2014.webp`
- `public/images/vehicles-dark/bmw-serie-5-2005-2010.webp`
- `public/images/vehicles-dark/ford-mondeo-2005-2011.webp`
- `public/images/vehicles-dark/ford-tourneo-2005-2014.webp`

Carica tutti i file, poi premi **Aggiorna database** e ricarica la Dashboard. Non servono SSH o nuova build. Non caricare database, `.env`, test, documentazione, anteprima o PNG originali. Il test Dashboard verifica la rimozione delle attività completate e l'importazione senza servizi esterni.

## Traduzioni

Completate le 159 schede dell'allegato: 39 titoli e 157 descrizioni in IT/EN; due schede richiedono solo il titolo. Riutilizzate le traduzioni esistenti quando il testo coincide. Tradotte anche sei descrizioni e due titoli locali aggiuntivi. Completate tutte le 40 descrizioni locali incomplete.

Tutte le 598 descrizioni locali sono tradotte: 462 schermi, 118 camere, 18 altoparlanti. Nessun titolo o descrizione locale mancante. Nessun titolo o HTML spagnolo originale modificato. Traduzioni effettuate nella conversazione, senza inviare i testi a un servizio esterno. Tre prodotti dell'allegato non sono presenti localmente: cataloghi pronti per il server, senza creare prodotti fittizi.

I cataloghi mantengono il sorgente esatto dell'allegato. Sei sorgenti locali differiscono dal testo ricevuto; le traduzioni locali sono associate al testo locale. Dopo la normalizzazione degli spazi e delle righe, l'importazione locale applica i cataloghi a 597 descrizioni su 598: la scheda BMW E28/E38 conserva la traduzione del suo sorgente locale, diverso dall'allegato. L'importazione continua a rifiutare testi con specifiche diverse.

Aggiornato il comando PHP per accettare gli a capo e gli spazi di formattazione adiacenti ai tag di blocco. Gli spazi fra elementi inline restano significativi. Gli originali rimangono identici; una traduzione viene importata solo se il sorgente corrisponde dopo questa normalizzazione. Conservata la gestione dell'HTML vuoto.

## Immagini e generazioni

Completati tutti i 14 percorsi richiesti. Aggiunte cinque immagini per i cambi radicali di carrozzeria compresi nei range: Galaxy prima generazione, Mondeo dal 2007, C-Max dal 2010, Toledo dal 2012 e Tourneo Connect dal 2013. Il resolver sceglie i file specifici per anno. Aggiornato il catalogo generazioni per associare il nome generico Tourneo alla carrozzeria Connect indicata nella descrizione del prodotto, distinguendo le due generazioni.

Generati 14 nuovi scatti, ripulite con imagegen le targhe delle foto Focus e Galaxy esistenti, riutilizzate tre immagini della stessa carrozzeria. Sedici risultati imagegen e tre riusi, per 19 WEBP finali. I file e i prompt sono documentati in `image-manifest.json` e `PROMPT-IMMAGINI.md`; anteprima `contact-sheet.jpg`.

I nomi dei file richiesti mantengono gli intervalli ricevuti e non certificano la produzione in ogni anno. Per «BMW Serie Z» è rappresentata la Z3, nominata nella descrizione; la produzione Z1 terminò nel 1991 ([BMW](https://newsroom.bmwgroup.com/global/75-years-of-the-bmw-roadster-the-bmw-3151-and-its-successors/)). La Toledo III è la carrozzeria alta introdotta nel 2004 ([SEAT](https://www.seatcocheshistoricos.es/SEATHistoricos/en/2000/toledomk3.php)); la IV, con carrozzeria diversa, arriva nel 2012 ([RTE](https://www.rte.ie/lifestyle/motors/2012/0917/337890-seat-toledo/)). Le generazioni Galaxy sono separate nel 2006 ([ADAC](https://www.adac.de/rund-ums-fahrzeug/autokatalog/marken-modelle/ford/galaxy/?filter=NONE)). Le compatibilità dei prodotti non sono state modificate.

Nel database locale resta una sola immagine da preparare, fuori dall'allegato: **BMW Serie 2, 2011–2020**. Questa attività non è stata nascosta. Le attività relative alle 14 immagini richieste risultano completate.

## Verifiche

30 test superati, 2875 asserzioni: traduzioni e Dashboard, normalizzazione HTML compatto/formattato, rifiuto delle specifiche modificate e degli spazi inline differenti, aggiornamento database, immagini e importatore. Verificata la conservazione delle traduzioni a sorgente invariato e invalidazione a testo cambiato.

JSON validi e senza chiavi duplicate. Tag HTML, attributi, link e sequenze numeriche preservati nelle descrizioni dell'allegato e nelle 40 descrizioni locali elaborate. Originali spagnoli confrontati con lo stato iniziale. Diciannove WEBP decodificabili, fotografie ispezionate, ZIP confrontato byte per byte con i file finali. Checksum in `SHA256SUMS.txt`, elenco esatto in `FILES-ARUBA.txt`, riepilogo in `VERIFICHE.json`.

Le modifiche preesistenti a CatalogVariantMatchController, CatalogPriceUpdater, RadioVariantConfigurationMatchTest e i cataloghi autogenesi locali sono state lasciate intatte ed escluse dal pacchetto.
