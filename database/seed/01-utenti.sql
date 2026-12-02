INSERT INTO utenti (nome, cognome, data_nascita, email, recapito)
VALUES
    ('Anna', 'Rossi', '1995-04-12', 'anna.rossi@example.test', '3331234567'),
    ('Marco', 'Bianchi', '1988-09-25', 'marco.bianchi@example.test', '3337654321'),
    ('Giulia', 'Verdi', '2001-01-30', 'giulia.verdi@example.test', '1234567890'),
    ('Giuseppe', 'Rossi', '2004-04-16', 'giuseppe.rossi@example.test', '3356298462'),
    ('Luca', 'Conti', '1999-04-12', 'luca.conti@example.test', '3200000001'),
    ('Sara', 'Neri', '2001-08-23', 'sara.neri@example.test', '3200000002'),
    ('Matteo', 'Ricci', '2000-02-17', 'matteo.ricci@example.test', '3200000003'),
    ('Elena', 'Galli', '2002-11-06', 'elena.galli@example.test', '3200000004')
ON DUPLICATE KEY UPDATE
    nome = VALUES(nome),
    cognome = VALUES(cognome),
    data_nascita = VALUES(data_nascita),
    recapito = VALUES(recapito);
