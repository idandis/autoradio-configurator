# Post-importazione — 27 novembre 2026

Carica il contenuto di `output/post-import-2026-11-27/aruba-post-import.zip` nella cartella Laravel su Aruba mantenendo i percorsi. Sono esattamente 22 file: 12 cataloghi JSON, 9 immagini WEBP e il comando PHP per gestire le descrizioni HTML vuote.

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
- `public/images/vehicles-dark/citroen-c4-grand-picasso-2006-2013.webp`
- `public/images/vehicles-dark/renault-logan-2012-2019.webp`
- `public/images/vehicles-dark/fiat-doblo-2011-2015.webp`
- `public/images/vehicles-dark/citroen-jumper-2006-2024.webp`
- `public/images/vehicles-dark/alfa-romeo-brera-2005-2011.webp`
- `public/images/vehicles-dark/lada-xray-2012-2017.webp`
- `public/images/vehicles-dark/ford-kuga-2012-2019.webp`
- `public/images/vehicles-dark/volkswagen-polo-5-2008-2020.webp`
- `public/images/vehicles-dark/renault-symbol-2012-2017.webp`
- `app/Console/Commands/TranslateConfiguratorProductDescriptions.php`

Carica tutti i file, poi premi **Aggiorna database** e ricarica la Dashboard. Non servono SSH, nuove build o richieste a servizi esterni. Non caricare database, `.env`, test, documentazione, anteprima o PNG originali. Le attività completate spariscono dalla Dashboard; il comportamento è verificato dai test.

## Traduzioni

Completati i sei titoli mancanti e le descrizioni delle 51 schede elencate, in italiano e inglese. Nessun testo inviato a servizi esterni per tradurlo. Conservati modelli, anni, specifiche, limitazioni delle varianti, HTML, attributi e link. Nessuna correzione delle discrepanze presenti negli originali (per esempio dimensioni diverse fra titolo e descrizione).

L'allegato Alfa Romeo 159/Brera/Spider contiene solo `<p> </p>`: nessun contenuto inventato. Il database locale ha invece una descrizione completa, tradotta e conservata nel catalogo. L'aggiornamento PHP riconosce HTML senza testo e lo conserva identico nelle due lingue, senza sovrascrivere la voce completa del catalogo e senza invocare servizi esterni. Il test copre proprio questo caso.

Tutte le 596 descrizioni locali hanno italiano e inglese: 460 schermi, 118 camere e 18 altoparlanti. I cataloghi descrizioni sono riallineati ai sorgenti locali esatti, inclusi spazi e righe. Per le 50 schede con contenuto nell'allegato, il sorgente coincide con quello locale. Nessun titolo o HTML spagnolo originale è stato modificato. Nessun titolo o descrizione locale mancante nelle tre categorie.

## Immagini

Quattro fotografie nuove con lo strumento imagegen integrato: Grand C4 Picasso prima generazione, Renault Logan seconda generazione, Fiat Doblo seconda generazione e Citroen Jumper seconda generazione. Riutilizzate le foto esistenti Brera, Xray, Kuga e Polo della carrozzeria richiesta. La fotografia Renault Logan è riutilizzata anche per Symbol. Nessuna foto generata separatamente per facelift o lievi differenze. Tutti i finali nei nove percorsi richiesti, WEBP decodificabili e ispezionati nell'anteprima `contact-sheet.jpg`.

I range dei nomi file riproducono quelli ricevuti e non certificano gli anni reali di produzione o compatibilità. XRAY è rappresentata dalla versione di serie, commercializzata dal 2016 ([LADA](https://ladarymco.com/press-releases/section_17721/110744)); la carrozzeria Grand C4 Picasso è quella della prima generazione ([Citroen](https://www.media.stellantis.com/em-en/citroen/press/citroen-grand-c4-spacetourer-bows-out-ending-a-saga-of-almost-30-years-of-innovative-multi-purpose-vehicles)). La corrispondenza di carrozzeria Symbol/Logan è coerente con la presentazione del nuovo Symbol del 2012 ([UOL](https://www.uol.com.br/carros/noticias/redacao/2012/11/01/renault-symbol-copia-novo-logan-melhora-muito-e-abre-caminho-para-o-brasil.htm)). Non sono state modificate le compatibilità dei prodotti.

Prompt delle quattro generazioni: `PROMPT-IMMAGINI.md`. Percorsi sorgente e riusi: `image-manifest.json`.

## Verifiche

27 test superati, 1763 asserzioni. Coperti importazione Dashboard senza richieste esterne, titoli e descrizioni dei nuovi prodotti, HTML vuoto, immagini per ogni anno richiesto e rimozione delle attività completate. Verificato l'importatore: salva l'HTML originale, conserva le traduzioni a testo invariato e le invalida quando il testo cambia.

JSON validi e senza chiavi duplicate; tutte le 596 descrizioni locali corrispondono ai cataloghi e mantengono i tag HTML. Sequenze numeriche preservate nelle 51 descrizioni elaborate. Originali spagnoli confrontati con lo stato iniziale. Zero traduzioni e zero immagini auto mancanti nel database locale. ZIP confrontato byte per byte con i file finali; elenco esatto in `FILES-ARUBA.txt`, checksum in `SHA256SUMS.txt`, riepilogo in `VERIFICHE.json`.
