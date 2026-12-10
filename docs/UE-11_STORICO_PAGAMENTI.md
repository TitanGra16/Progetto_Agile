# Storico pagamenti nella ricerca iscritti

Reception e gestore possono consultare lo storico dei pagamenti direttamente dai risultati di **Cerca iscritto**.

## Utilizzo

1. Accedere come reception o gestore e aprire `ricerca-iscritto.php`.
2. Cercare l'iscritto per nome, cognome o codice.
3. Aprire la tendina **Storico pagamenti e ricevute** nella sua scheda. Il numero tra parentesi indica quanti pagamenti sono presenti.
4. Consultare data, abbonamento acquistato, importo e metodo di pagamento.
5. Selezionare **Ricevuta n. ...** per aprire il documento in una nuova scheda, mantenendo la ricerca.

La tendina è inizialmente chiusa. Lo storico mostra prima i pagamenti più recenti e comprende anche i pagamenti privi di ricevuta, indicati con **Non disponibile**. Se non ci sono pagamenti viene mostrato un messaggio dedicato.

Gli iscritti continuano a vedere soltanto le proprie ricevute nell'area personale. La ricerca e lo storico sono riservati a reception e gestore anche con accesso diretto alla pagina.

Non sono richieste nuove migration o modifiche ai dati esistenti.

## Verifica

- Cercare due iscritti diversi e verificare che ciascuna tendina mostri solo i suoi pagamenti.
- Verificare che un iscritto senza pagamenti mostri lo storico vuoto.
- Aprire una ricevuta come reception e come gestore.
- Verificare che un account con il solo ruolo iscritto non possa accedere alla ricerca o alle ricevute di un altro utente.
- Da telefono verificare che la tabella scorra all'interno della tendina senza allargare la pagina.

I test del repository verificano l'isolamento tra utenti, l'ordinamento, il nome storico dell'abbonamento e i pagamenti con o senza ricevuta. I dati dei test sono inseriti in transazioni annullate al termine.
