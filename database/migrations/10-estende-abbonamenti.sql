-- Le righe UE-09 restano registrate, senza dedurre condizioni storiche dal catalogo.
ALTER TABLE abbonamenti
    ADD COLUMN nome_acquistato VARCHAR(100) NULL,
    ADD COLUMN categoria_acquistata ENUM('SINGOLO', 'PACCHETTO', 'TEMPO') NULL,
    ADD COLUMN servizi_inclusi JSON NULL,
    ADD COLUMN durata_mesi SMALLINT UNSIGNED NULL,
    ADD COLUMN data_inizio DATE NULL,
    ADD COLUMN data_scadenza DATE NULL,
    ADD COLUMN ingressi_iniziali SMALLINT UNSIGNED NULL,
    ADD COLUMN ingressi_residui SMALLINT UNSIGNED NULL,
    ADD COLUMN stato ENUM('REGISTRATO', 'CONFERMATO', 'ANNULLATO') NOT NULL DEFAULT 'REGISTRATO',
    ADD COLUMN chiave_acquisto CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD UNIQUE KEY uq_abbonamento_chiave_acquisto (chiave_acquisto),
    ADD KEY idx_abbonamento_utente_periodo (utente_id, stato, data_inizio, data_scadenza),
    ADD CONSTRAINT chk_abbonamento_date CHECK (
        data_scadenza IS NULL OR (data_inizio IS NOT NULL AND data_scadenza > data_inizio)
    ),
    ADD CONSTRAINT chk_abbonamento_ingressi CHECK (
        (ingressi_iniziali IS NULL AND ingressi_residui IS NULL)
        OR (ingressi_iniziali IS NOT NULL AND ingressi_iniziali > 0
            AND ingressi_residui IS NOT NULL AND ingressi_residui <= ingressi_iniziali)
    ),
    ADD CONSTRAINT chk_abbonamento_confermato_dati CHECK (
        stato <> 'CONFERMATO' OR (
            nome_acquistato IS NOT NULL AND categoria_acquistata IS NOT NULL
            AND servizi_inclusi IS NOT NULL AND JSON_TYPE(servizi_inclusi) = 'ARRAY'
            AND data_inizio IS NOT NULL AND chiave_acquisto IS NOT NULL
        )
    ),
    ADD CONSTRAINT chk_abbonamento_confermato_categoria CHECK (
        stato <> 'CONFERMATO'
        OR (
            categoria_acquistata = 'TEMPO'
            AND durata_mesi IS NOT NULL AND durata_mesi > 0
            AND data_scadenza IS NOT NULL
            AND ingressi_iniziali IS NULL AND ingressi_residui IS NULL
        )
        OR (
            categoria_acquistata IN ('SINGOLO', 'PACCHETTO')
            AND durata_mesi IS NULL AND data_scadenza IS NULL
            AND ingressi_iniziali IS NOT NULL AND ingressi_residui IS NOT NULL
            AND (categoria_acquistata <> 'SINGOLO' OR ingressi_iniziali = 1)
        )
    );
