-- Struttura minima dell'acquisto: l'assegnazione e l'attivazione spettano alla UE-10.
CREATE TABLE abbonamenti (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    utente_id BIGINT UNSIGNED NOT NULL,
    tipo_abbonamento_id BIGINT UNSIGNED NOT NULL,
    prezzo_concordato DECIMAL(10,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_abbonamento_prezzo CHECK (prezzo_concordato > 0),
    CONSTRAINT fk_abbonamento_utente FOREIGN KEY (utente_id)
        REFERENCES utenti(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_abbonamento_tipo FOREIGN KEY (tipo_abbonamento_id)
        REFERENCES tipi_abbonamento(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ogni riga registra un saldo gia avvenuto, senza avviare transazioni bancarie.
CREATE TABLE pagamenti (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    abbonamento_id BIGINT UNSIGNED NOT NULL,
    importo DECIMAL(10,2) NOT NULL,
    data_pagamento TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    metodo_pagamento VARCHAR(20) NOT NULL,
    UNIQUE KEY uq_pagamento_abbonamento (abbonamento_id),
    CONSTRAINT chk_pagamento_importo CHECK (importo > 0),
    CONSTRAINT chk_pagamento_metodo CHECK (metodo_pagamento IN ('CONTANTI', 'CARTA')),
    CONSTRAINT fk_pagamento_abbonamento FOREIGN KEY (abbonamento_id)
        REFERENCES abbonamenti(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
