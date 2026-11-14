<?php

declare(strict_types=1);

namespace Notation\Tests;

use Notation\Database;
use Notation\DejaNoteException;
use Notation\FilmInconnuException;
use Notation\NotationRepository;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Tests d'intégration du CRUD, sur la vraie base MySQL et avec les vrais comptes de l'application
 * (app_lecture et app_ecriture) : on vérifie aussi que leurs droits limités suffisent.
 *
 * Les tests travaillent avec Théo (inscrit, aucune note) sur le film 15 (jamais noté), puis
 * suppriment ce qu'ils ont créé. Les notations des autres internautes ne sont jamais modifiées.
 */
final class NotationRepositoryTest extends TestCase
{
    private const THEO = 'theo.nguyen@example.org';
    private const LEA = 'lea.martin@example.org';
    private const FILM_LIBRE = 15;
    private const NOTATION_DE_LEA = 1;   // Léa, « Le Voyage de Chihiro », note 9

    private NotationRepository $depot;

    protected function setUp(): void
    {
        $this->depot = new NotationRepository(Database::lecture(), Database::ecriture());
        $this->nettoyer();
    }

    protected function tearDown(): void
    {
        $this->nettoyer();
    }

    private function nettoyer(): void
    {
        Database::ecriture()->prepare('DELETE FROM notation WHERE email_internaute = :e')->execute(['e' => self::THEO]);
    }

    public function testCreerPuisLireParFilmEtParInternaute(): void
    {
        $id = $this->depot->creer(self::THEO, self::FILM_LIBRE, 7);

        $parFilm = $this->depot->parFilm(self::FILM_LIBRE);
        self::assertCount(1, $parFilm);
        self::assertSame($id, (int) $parFilm[0]['id']);
        self::assertSame(7, (int) $parFilm[0]['note']);
        self::assertSame('Théo', $parFilm[0]['prenom']);

        $parInternaute = $this->depot->parInternaute(self::THEO);
        self::assertCount(1, $parInternaute);
        self::assertSame('Le Comte de Monte-Cristo', $parInternaute[0]['titre']);
    }

    public function testLaNoteZeroEstAcceptee(): void
    {
        $this->depot->creer(self::THEO, self::FILM_LIBRE, 0);
        self::assertSame(0, $this->depot->noteDe(self::THEO, self::FILM_LIBRE));
    }

    public function testUnInternauteNePeutPasNoterDeuxFoisLeMemeFilm(): void
    {
        $this->depot->creer(self::THEO, self::FILM_LIBRE, 7);
        $this->expectException(DejaNoteException::class);
        $this->depot->creer(self::THEO, self::FILM_LIBRE, 3);
    }

    public function testNoterUnFilmInexistantEstRefuse(): void
    {
        $this->expectException(FilmInconnuException::class);
        $this->depot->creer(self::THEO, 999999, 5);
    }

    public function testLaBaseRefuseUneNoteHorsEchelleMemeSiLaValidationEtaitContournee(): void
    {
        $this->expectException(PDOException::class);
        $this->depot->creer(self::THEO, self::FILM_LIBRE, 11);
    }

    public function testLAuteurModifieSaNote(): void
    {
        $id = $this->depot->creer(self::THEO, self::FILM_LIBRE, 7);
        self::assertTrue($this->depot->modifier($id, self::THEO, 4));
        self::assertSame(4, $this->depot->noteDe(self::THEO, self::FILM_LIBRE));
        // donner la même note est aussi un succès (la notation existe et lui appartient)
        self::assertTrue($this->depot->modifier($id, self::THEO, 4));
    }

    public function testPersonneNeModifieLaNotationDUnAutre(): void
    {
        self::assertFalse($this->depot->modifier(self::NOTATION_DE_LEA, self::THEO, 1));
        self::assertSame(9, $this->depot->noteDe(self::LEA, 6));
    }

    public function testLAuteurSupprimeSaNotation(): void
    {
        $id = $this->depot->creer(self::THEO, self::FILM_LIBRE, 7);
        self::assertTrue($this->depot->supprimer($id, self::THEO, false));
        self::assertNull($this->depot->auteur($id));
    }

    public function testUnInternauteNeSupprimePasLaNotationDUnAutre(): void
    {
        self::assertFalse($this->depot->supprimer(self::NOTATION_DE_LEA, self::THEO, false));
        self::assertSame(self::LEA, $this->depot->auteur(self::NOTATION_DE_LEA));
    }

    public function testUnAdministrateurPeutSupprimerToutesLesNotations(): void
    {
        $id = $this->depot->creer(self::THEO, self::FILM_LIBRE, 7);
        self::assertTrue($this->depot->supprimer($id, 'moderation@example.org', true));
        self::assertNull($this->depot->auteur($id));
    }

    public function testUneValeurPiegeeResteUneSimpleValeur(): void
    {
        // avec une requête préparée, « ' OR '1'='1 » est cherché tel quel : aucun résultat
        self::assertSame([], $this->depot->parInternaute("' OR '1'='1"));
        self::assertFalse($this->depot->supprimer(self::NOTATION_DE_LEA, "' OR '1'='1", false));
        self::assertSame(self::LEA, $this->depot->auteur(self::NOTATION_DE_LEA));
    }

    public function testLeCompteDeLectureNePeutPasLireLesEmpreintesDeMotDePasse(): void
    {
        $this->expectException(PDOException::class);
        Database::lecture()->query('SELECT mot_de_passe FROM internaute');
    }

    public function testLeCompteDeLectureNePeutPasEcrire(): void
    {
        $this->expectException(PDOException::class);
        Database::lecture()->exec('DELETE FROM notation WHERE id = ' . self::NOTATION_DE_LEA);
    }

    public function testLeCompteDEcritureNePeutPasChangerLAuteurDUneNotation(): void
    {
        $this->expectException(PDOException::class);
        Database::ecriture()->exec("UPDATE notation SET email_internaute = 'theo.nguyen@example.org' WHERE id = 1");
    }

    public function testLeCompteDEcritureNePeutPasToucherAuxFilmsNiAuxInternautes(): void
    {
        foreach (
            [
                'DELETE FROM film WHERE id = 15',
                "INSERT INTO internaute (email, nom, prenom, mot_de_passe) VALUES ('x@example.org', 'X', 'X', 'x')",
                'DROP TABLE notation',
            ] as $sql
        ) {
            try {
                Database::ecriture()->exec($sql);
                self::fail("Requête acceptée alors qu'elle devait être refusée : $sql");
            } catch (PDOException $e) {
                self::assertSame(1142, (int) $e->errorInfo[1], $sql);
            }
        }
    }
}
