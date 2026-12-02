-- Account demo associati agli iscritti presenti nel seed utenti.
INSERT INTO account (id, password_hash, stato)
SELECT
    utenti.id,
    CASE
        WHEN utenti.email IN (
            'marco.bianchi@example.test', -- RECEPTION
            'giulia.verdi@example.test', -- ISCRITTO, ISTRUTTORE
            'giuseppe.rossi@example.test', -- GESTORE
            'luca.conti@example.test', -- ISCRITTO DEMO
            'sara.neri@example.test',
            'matteo.ricci@example.test',
            'elena.galli@example.test'
        ) THEN '$2y$12$ks3FSGYgzyhQ83Bj7DrHJuIc03IOw9kxuakqiJBqwDdMoykeTcwlC'
        ELSE NULL
    END,
    CASE
        WHEN utenti.email IN (
            'marco.bianchi@example.test',
            'giulia.verdi@example.test',
            'giuseppe.rossi@example.test',
            'luca.conti@example.test',
            'sara.neri@example.test',
            'matteo.ricci@example.test',
            'elena.galli@example.test'
        ) THEN 'ACTIVE'
        ELSE 'PENDING'
    END
FROM utenti
WHERE utenti.email IN (
    'anna.rossi@example.test', -- ISCRITTO DA ATTIVARE
    'marco.bianchi@example.test',
    'giulia.verdi@example.test',
    'giuseppe.rossi@example.test',
    'luca.conti@example.test',
    'sara.neri@example.test',
    'matteo.ricci@example.test',
    'elena.galli@example.test'
)
ON DUPLICATE KEY UPDATE
    password_hash = IF(account.stato = 'ACTIVE', account.password_hash, VALUES(password_hash)),
    stato = IF(account.stato = 'ACTIVE', account.stato, VALUES(stato));
