<?php

declare(strict_types=1);

namespace Notation;

/** L'internaute a déjà noté ce film : il doit modifier sa note au lieu d'en créer une deuxième. */
final class DejaNoteException extends \RuntimeException
{
}
