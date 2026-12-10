# UE-12 — Verifica visualizzazione abbonamento attivo

## Verifica automatica

```bash
composer test:unit
```

La suite deve terminare senza errori.

## Verifica manuale

1. Avviare il progetto con il comando previsto dal repository.
2. Accedere con un account che ha il ruolo `ISCRITTO`.
3. Aprire l’area iscritto.
4. Controllare che la sezione dell’abbonamento mostri:
   - nome e tipo di abbonamento;
   - servizi inclusi;
   - ingressi residui per un pacchetto;
   - data di scadenza per un abbonamento a tempo.
5. Provare un account senza abbonamento attivo e verificare che venga mostrato il messaggio corretto.
6. Provare ad aprire l’area senza autenticazione e verificare il reindirizzamento al login.

## Casi controllati

- Un pacchetto con ingressi residui viene mostrato come attivo.
- Un pacchetto con zero ingressi residui non viene mostrato come attivo.
- Un abbonamento a tempo scaduto non viene mostrato come attivo.
- Un abbonamento non confermato non viene mostrato come attivo.
- La data di scadenza non viene considerata valida nel giorno stesso della scadenza.
