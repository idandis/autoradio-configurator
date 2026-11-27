# Post-importazione — 23 novembre 2026

Carica il contenuto di `output/post-import-2026-11-23/aruba-post-import.zip` nella cartella Laravel di Aruba, mantenendo i percorsi. I file esatti sono:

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

Poi premi **Aggiorna database** e ricarica la Dashboard. I cataloghi vengono importati senza SSH e senza servizi esterni; le attività di traduzione completate spariscono. Non servono build, file PHP o immagini aggiuntive per questo allegato. Non caricare database, `.env`, test o documentazione.

Completate le tre descrizioni richieste (Opel Zafira, Opel Zafira Tesla, Nissan Navara) e tutte le 19 descrizioni locali incomplete, che includono quelle tre schede. Tutte le 600 descrizioni locali sono tradotte: 464 schermi, 118 camere e 18 altoparlanti. Completati anche tre titoli locali mancanti: Peugeot 407, Volkswagen Touran e Polo. Nessuna traduzione locale mancante nelle tre categorie.

Gli originali spagnoli non sono stati modificati. Per le tre schede richieste, i cataloghi conservano esattamente il sorgente dell’allegato; il database locale contiene traduzioni del proprio sorgente, che differisce dall’allegato. L’importazione applica le traduzioni solo quando il sorgente corrisponde, evitando traduzioni associate a testi diversi. Se il server ha sorgenti differenti dall’allegato, quelle schede richiederanno una nuova verifica.

Traduzioni effettuate nella conversazione, senza inviare testi a servizi esterni. Verificati tag HTML, attributi e sequenza numerica di tutte le descrizioni elaborate. Le traduzioni degli import successivi vengono conservate a sorgente invariato e invalidate quando cambia il testo. I test verificano anche l’importazione Dashboard senza richieste esterne e la rimozione delle attività completate.

25 test superati, 1032 asserzioni. JSON validi, originali locali confrontati con lo stato iniziale (la Suzuki SX4 è stata aggiornata da un processo concorrente e tradotta sul nuovo sorgente), contenuto ZIP verificato contro i file finali. Nessuna immagine richiesta nell’ultimo allegato.
