-- Il nuovo acquisto conserva separati gli ingressi comprati e quelli gia disponibili.
ALTER TABLE abbonamenti
    ADD COLUMN ingressi_riportati SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    DROP CHECK chk_abbonamento_ingressi,
    ADD CONSTRAINT chk_abbonamento_ingressi CHECK (
        (ingressi_iniziali IS NULL AND ingressi_residui IS NULL AND ingressi_riportati = 0)
        OR (ingressi_iniziali IS NOT NULL AND ingressi_iniziali > 0
            AND ingressi_residui IS NOT NULL
            AND ingressi_residui <= ingressi_iniziali + ingressi_riportati)
    );
