<?php

declare(strict_types=1);

namespace Notation\Tests;

use Notation\Validation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires de la validation des entrées (aucune base de données).
 */
final class ValidationTest extends TestCase
{
    public function testUneNoteDe0A10EstAcceptee(): void
    {
        self::assertSame(0, Validation::note('0'));
        self::assertSame(7, Validation::note('7'));
        self::assertSame(10, Validation::note('10'));
        self::assertSame(5, Validation::note(5));
    }

    /** @return array<string, array{mixed}> */
    public static function notesRefusees(): array
    {
        return [
            'au-dessus de 10' => ['11'],
            'négative' => ['-1'],
            'décimale' => ['5.5'],
            'texte' => ['sept'],
            'vide' => [''],
            'injection SQL' => ['5 OR 1=1'],
            'injection SQL avec commentaire' => ["5; DROP TABLE notation; --"],
            'tableau (note[]=5)' => [['5']],
            'absente' => [null],
        ];
    }

    #[DataProvider('notesRefusees')]
    public function testUneNoteInvalideEstRefusee(mixed $saisie): void
    {
        self::assertNull(Validation::note($saisie));
    }

    public function testUnIdentifiantDoitEtreUnEntierPositif(): void
    {
        self::assertSame(12, Validation::identifiant('12'));
        self::assertNull(Validation::identifiant('0'));
        self::assertNull(Validation::identifiant('-3'));
        self::assertNull(Validation::identifiant('1 OR 1=1'));
        self::assertNull(Validation::identifiant('99999999999'));
    }

    public function testEmail(): void
    {
        self::assertSame('lea.martin@example.org', Validation::email('  lea.martin@example.org '));
        self::assertNull(Validation::email("' OR '1'='1"));
        self::assertNull(Validation::email('lea.martin.example.org'));
        self::assertNull(Validation::email(str_repeat('a', 250) . '@x.fr'));
        self::assertNull(Validation::email(['lea@example.org']));
    }

    public function testMotDePasse(): void
    {
        self::assertSame('Lea-Demo-2026', Validation::motDePasse('Lea-Demo-2026'));
        self::assertNull(Validation::motDePasse(''));
        self::assertNull(Validation::motDePasse(str_repeat('x', 201)));
        self::assertNull(Validation::motDePasse(['a']));
    }
}
