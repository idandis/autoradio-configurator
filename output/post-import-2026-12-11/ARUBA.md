# Post-importazione — 11 dicembre 2026

Carica il contenuto di `output/post-import-2026-12-11/aruba-post-import.zip` nella cartella del progetto Laravel su Aruba, mantenendo i percorsi. Sono esattamente **16 file**: 12 cataloghi JSON, il comando PHP per importazione offline e 3 WEBP.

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
- `app/Console/Commands/TranslateConfiguratorProductDescriptions.php`
- `public/images/vehicles-dark/hyundai-tucson-ix35-2018-2020.webp`
- `public/images/vehicles-dark/toyota-land-cruiser-prado-2004-2009.webp`
- `public/images/vehicles-dark/chevrolet-aveo-2-sonic-t300-2011-2015.webp`

Dopo aver caricato tutti i file, premi **Aggiorna database** e ricarica la Dashboard. Non servono SSH né nuova build. Non caricare database, `.env`, test, documentazione, anteprima o PNG originali. Il comando PHP incluso mantiene il supporto ai sorgenti HTML con diversa formattazione degli spazi già introdotto nel pacchetto precedente.

## Risultati

Completate tutte le 6 schede dell'allegato: titoli e descrizioni in italiano e inglese. Completate anche le 4 descrizioni locali aggiuntive per Honda Civic Hatchback, Jeep Renegade, BMW Serie 3/5 e Fiat Ducato. Nessun titolo o HTML spagnolo modificato. Traduzioni redatte nella conversazione senza chiamate API esterne per i testi.

Tutte le 604 descrizioni locali sono tradotte: 468 schermi, 118 camere, 18 altoparlanti. Nessun titolo o descrizione locale mancante. L'importazione offline forzata ha applicato tutte le 604 descrizioni per ciascuna lingua. Riallineata anche la voce catalogo Renault Kadjar al sorgente locale con entità `&quot;`, mantenendo le traduzioni esistenti.

I 6 cataloghi descrizioni e i 6 cataloghi titoli sono inclusi per distribuire il catalogo completo. Le modifiche di questo intervento riguardano i 4 cataloghi screen; gli altri sono inclusi nella loro versione corrente.

## Immagini

- Hyundai Tucson IX35 2018–2020: riutilizzata la foto Tucson TL 2015–2018, stessa carrozzeria prima del facelift; il nome del prodotto e gli anni originali rimangono invariati.
- Toyota Land Cruiser Prado 2004–2009: riutilizzata la foto Prado J120 2002–2009, stessa generazione.
- Chevrolet Aveo 2 Sonic T300 2011–2015: nuova foto imagegen integrato, carrozzeria hatchback cinque porte pre-facelift. Nessun testo o persona.

Percorsi finali, sorgenti e dimensioni sono in `image-manifest.json`; prompt e modalità in `PROMPT-IMMAGINI.md`; anteprima in `contact-sheet.jpg`. Il resolver riconosce le tre immagini e i test verificano che le relative attività scompaiano dalla Dashboard.

Resta una sola attività immagini locale precedente, esterna all'allegato: **BMW Serie 2 2011–2020**. Non viene nascosta né segnata come completata.

## Verifiche

30 test pertinenti superati, 2922 asserzioni: traduzioni titoli/descrizioni, importazione HTML, conservazione delle traduzioni a sorgente invariato, invalidazione a sorgente cambiato, Aggiorna database senza servizi esterni e rimozione attività Dashboard, riconoscimento immagini. Estesi i test esistenti con le 6 schede e i 3 veicoli richiesti.

JSON validi senza chiavi duplicate; tag HTML, link e sequenze numeriche delle nuove descrizioni conservati; originali spagnoli confrontati con lo snapshot iniziale e identici; WEBP decodificati e ispezionati visivamente; ZIP confrontato byte per byte con i file da caricare. Elenco esatto in `FILES-ARUBA.txt`, hash in `SHA256SUMS.txt`, riepilogo in `VERIFICHE.json`.

Riferimenti per l'identificazione: [Tucson TL e facelift 2018](https://www.autoevolution.com/hyundai/ix35-tucson/), [Aveo T300](https://www.chevyman.ru/en/Aveo/T300/main/structure/obschie-svedeniya-ob-avtomobile).
