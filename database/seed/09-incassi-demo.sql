-- ID utenti e tipi come definiti nei seed 01-utenti e 08-tipi-abbonamento.
INSERT INTO abbonamenti (
    id, utente_id, tipo_abbonamento_id, prezzo_concordato, nome_acquistato,
    categoria_acquistata, servizi_inclusi, durata_mesi, data_inizio,
    data_scadenza, ingressi_iniziali, ingressi_residui, stato, chiave_acquisto
) VALUES
    (1, 7, 1, 15.00, 'Ingresso singolo', 'SINGOLO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2021-03-10', NULL, 1, 1, 'CONFERMATO', REPEAT('a', 64)),
    (2, 5, 4, 110.00, 'Pacchetto 12 ingressi', 'PACCHETTO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2021-12-01', NULL, 12, 12, 'CONFERMATO', REPEAT('b', 64)),
    (3, 7, 6, 2040.00, 'Annuale illimitato', 'TEMPO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), 12, '2022-01-02', '2023-01-02', NULL, NULL, 'CONFERMATO', REPEAT('c', 64)),
    (4, 7, 3, 100.00, 'Pacchetto 10 ingressi', 'PACCHETTO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2022-10-10', NULL, 10, 10, 'CONFERMATO', REPEAT('d', 64)),
    (5, 3, 2, 85.00, 'Pacchetto 8 ingressi', 'PACCHETTO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2023-02-20', NULL, 8, 8, 'CONFERMATO', REPEAT('e', 64)),
    (6, 3, 5, 190.00, 'Mensile illimitato', 'TEMPO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), 1, '2023-08-03', '2023-09-03', NULL, NULL, 'CONFERMATO', REPEAT('f', 64)),
    (7, 5, 2, 75.00, 'Pacchetto 8 ingressi promo', 'PACCHETTO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2024-06-15', NULL, 8, 8, 'CONFERMATO', REPEAT('g', 64)),
    (8, 5, 6, 1950.00, 'Annuale illimitato', 'TEMPO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), 12, '2024-07-10', '2025-07-10', NULL, NULL, 'CONFERMATO', REPEAT('h', 64)),
    (9, 6, 3, 95.00, 'Pacchetto 10 ingressi', 'PACCHETTO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2024-11-05', NULL, 10, 10, 'CONFERMATO', REPEAT('i', 64)),
    (10, 6, 2, 80.00, 'Pacchetto 8 ingressi', 'PACCHETTO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2025-02-14', NULL, 8, 8, 'CONFERMATO', REPEAT('j', 64)),
    (11, 6, 5, 200.00, 'Mensile illimitato', 'TEMPO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), 1, '2025-09-10', '2025-10-10', NULL, NULL, 'CONFERMATO', REPEAT('k', 64)),
    (12, 3, 4, 110.00, 'Pacchetto 12 ingressi', 'PACCHETTO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2026-01-12', NULL, 12, 12, 'CONFERMATO', REPEAT('l', 64)),
    (13, 7, 1, 15.00, 'Ingresso singolo', 'SINGOLO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2026-11-29', NULL, 1, 1, 'CONFERMATO', REPEAT('m', 64)),
    (14, 8, 3, 100.00, 'Pacchetto 10 ingressi', 'PACCHETTO', JSON_ARRAY('SALA_PESI', 'PISCINA', 'CORSI'), NULL, '2026-12-09', NULL, 10, 10, 'CONFERMATO', REPEAT('n', 64));

INSERT INTO pagamenti (abbonamento_id, importo, data_pagamento, metodo_pagamento)
VALUES
    (1, 15.00, '2021-03-10', 'CARTA'),
    (2, 110.00, '2021-12-01', 'CARTA'),
    (3, 2040.00, '2022-01-02', 'CARTA'),
    (4, 100.00, '2022-10-10', 'CARTA'),
    (5, 85.00, '2023-02-20', 'CARTA'),
    (6, 190.00, '2023-08-03', 'CARTA'),
    (7, 75.00, '2024-06-15', 'CARTA'),
    (8, 1950.00, '2024-07-10', 'CARTA'),
    (9, 95.00, '2024-11-05', 'CARTA'),
    (10, 80.00, '2025-02-14', 'CARTA'),
    (11, 200.00, '2025-09-10', 'CARTA'),
    (12, 110.00, '2026-01-12', 'CARTA'),
    (13, 15.00, '2026-11-29', 'CARTA'),
    (14, 100.00, '2026-12-09', 'CARTA');

-- L'ultimo pagamento è intenzionalmente senza ricevuta.
INSERT INTO ricevute (pagamento_id, nome_iscritto, cognome_iscritto)
SELECT pagamenti.id, utenti.nome, utenti.cognome
FROM pagamenti
INNER JOIN abbonamenti ON abbonamenti.id = pagamenti.abbonamento_id
INNER JOIN utenti ON utenti.id = abbonamenti.utente_id
WHERE abbonamenti.id BETWEEN 1 AND 13;
