<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Service\ValidatoreCorso;
use PHPUnit\Framework\TestCase;

final class ValidatoreCorsoTest extends TestCase
{
    public function testAccettaCorsoValidoConGiorniRicorrenti(): void
    {
        self::assertTrue((new ValidatoreCorso())->valida($this->corsoValido()));
    }

    public function testRifiutaCorsoSottoDurataMinima(): void
    {
        $corso = $this->corsoValido();
        $corso['ora_fine'] = '10:59';

        self::assertFalse((new ValidatoreCorso())->valida($corso));
    }

    public function testRifiutaCorsoSenzaGiorniValidi(): void
    {
        $corso = $this->corsoValido();
        $corso['giorni'] = ['lunedi', 'giorno-inesistente'];

        self::assertFalse((new ValidatoreCorso())->valida($corso));
    }

    public function testRifiutaMinimoPartecipantiSuperioreAlMassimo(): void
    {
        $corso = $this->corsoValido();
        $corso['minimo_partecipanti'] = '21';

        self::assertFalse((new ValidatoreCorso())->valida($corso));
    }

    public function testRifiutaTipologiaNonSupportata(): void
    {
        $corso = $this->corsoValido();
        $corso['tipo_corso'] = 'PISCINA';

        self::assertFalse((new ValidatoreCorso())->valida($corso));
    }

    public function testAccettaIdSalaSuperioreAlRangeDiIntUnsigned(): void
    {
        $corso = $this->corsoValido();
        $corso['sala_id'] = '4294967296';

        self::assertTrue((new ValidatoreCorso())->valida($corso));
    }

    /** @return array<string, mixed> */
    private function corsoValido(): array
    {
        return [
            'nome' => 'Yoga',
            'tipo_corso' => 'NORMALE',
            'descrizione' => 'Corso di yoga.',
            'ora_inizio' => '10:00',
            'ora_fine' => '11:00',
            'minimo_partecipanti' => '5',
            'max_partecipanti' => '20',
            'sala_id' => '3',
            'giorni' => ['lunedi', 'mercoledi'],
        ];
    }
}
