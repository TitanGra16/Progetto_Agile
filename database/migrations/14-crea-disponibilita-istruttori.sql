CREATE TABLE IF NOT EXISTS disponibilita_istruttori (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    account_id BIGINT UNSIGNED NOT NULL,
    giorno_settimana TINYINT UNSIGNED NOT NULL,
    ora_inizio TIME NOT NULL,
    ora_fine TIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CHECK (giorno_settimana BETWEEN 1 AND 7),
    CHECK (ora_inizio < ora_fine),
    UNIQUE KEY disponibilita_unica (
        account_id,
        giorno_settimana,
        ora_inizio,
        ora_fine
    ),

    CONSTRAINT fk_disponibilita_account
        FOREIGN KEY (account_id)
        REFERENCES account(id)
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
