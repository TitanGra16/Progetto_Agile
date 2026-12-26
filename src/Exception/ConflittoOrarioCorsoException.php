<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Exception;

use RuntimeException;

/** Eccezione lanciata quando l'orario di un corso si sovrappone a un altro nella stessa sala. */
final class ConflittoOrarioCorsoException extends RuntimeException
{
}
