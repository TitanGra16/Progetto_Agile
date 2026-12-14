CREATE TABLE IF NOT EXISTS corsi_istruttori (
    corso_id BIGINT UNSIGNED NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,

    ruolo ENUM('TITOLARE', 'SUPPLENTE') NOT NULL,

    titolare_unico BIGINT UNSIGNED
        GENERATED ALWAYS AS (
            CASE
                WHEN ruolo = 'TITOLARE' THEN corso_id
                ELSE NULL
            END
        ) STORED,

    PRIMARY KEY (corso_id, account_id),

    UNIQUE KEY un_titolare_per_corso (titolare_unico),

    CONSTRAINT fk_corsi_istruttori_corso
        FOREIGN KEY (corso_id)
        REFERENCES corsi(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_corsi_istruttori_account
        FOREIGN KEY (account_id)
        REFERENCES account(id)
        ON DELETE CASCADE

) ENGINE=InnoDB;
