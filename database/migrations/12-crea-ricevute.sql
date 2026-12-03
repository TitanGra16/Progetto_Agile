CREATE TABLE ricevute (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pagamento_id BIGINT UNSIGNED NOT NULL,
    nome_iscritto VARCHAR(100) NOT NULL,
    cognome_iscritto VARCHAR(100) NOT NULL,
    UNIQUE KEY uq_ricevuta_pagamento (pagamento_id),
    CONSTRAINT fk_ricevuta_pagamento FOREIGN KEY (pagamento_id)
        REFERENCES pagamenti(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
