<?php

declare(strict_types=1);

namespace Notation\Tests;

use Notation\Database;
use PHPUnit\Framework\TestCase;

/**
 * Tests fonctionnels : de vraies requêtes HTTP vers l'application, comme un navigateur
 * (cookies de session, jetons des formulaires). Chaque test part d'un navigateur « neuf ».
 */
final class ApplicationTest extends TestCase
{
    private const URL = 'http://localhost';
    private const THEO = ['theo.nguyen@example.org', 'Demo-Notation-2026'];
    private const MODERATION = ['moderation@example.org', 'Moderation-Demo-2026'];
    private const FILM_LIBRE = 15;
    private const NOTATION_DE_LEA = 1;

    private string $cookies;

    protected function setUp(): void
    {
        $this->cookies = (string) tempnam(sys_get_temp_dir(), 'cookies');
        $this->nettoyer();
    }

    protected function tearDown(): void
    {
        @unlink($this->cookies);
        $this->nettoyer();
    }

    private function nettoyer(): void
    {
        Database::ecriture()->prepare('DELETE FROM notation WHERE email_internaute = :e')->execute(['e' => self::THEO[0]]);
    }

    /**
     * @param array<string, string> $donnees
     * @return array{code: int, entetes: string, corps: string}
     */
    private function requete(string $methode, string $page, array $donnees = []): array
    {
        $curl = curl_init(self::URL . '/' . $page);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_CUSTOMREQUEST => $methode,
        ]);
        if ($methode === 'POST') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($donnees));
        }
        $reponse = (string) curl_exec($curl);
        $taille = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return ['code' => $code, 'entetes' => substr($reponse, 0, $taille), 'corps' => substr($reponse, $taille)];
    }

    /** Jeton anti-CSRF lu dans un formulaire de la page, comme le ferait un navigateur. */
    private function jeton(string $page): string
    {
        preg_match('/name="csrf" value="([a-f0-9]{64})"/', $this->requete('GET', $page)['corps'], $m);
        self::assertNotEmpty($m, "Aucun jeton CSRF dans $page");
        return $m[1];
    }

    /** @param array{string, string} $compte */
    private function connecter(array $compte): void
    {
        $r = $this->requete('POST', 'connexion.php', [
            'csrf' => $this->jeton('connexion.php'), 'email' => $compte[0], 'mot_de_passe' => $compte[1],
        ]);
        self::assertSame(303, $r['code'], 'connexion refusée');
    }

    private function noter(int $note, int $film = self::FILM_LIBRE): int
    {
        return $this->requete('POST', 'noter.php', [
            'csrf' => $this->jeton('film.php?id=' . $film), 'id_film' => (string) $film, 'note' => (string) $note,
        ])['code'];
    }

    private function idDeMaNotation(): int
    {
        $id = Database::lecture()->prepare('SELECT id FROM notation WHERE email_internaute = :e AND id_film = :f');
        $id->execute(['e' => self::THEO[0], 'f' => self::FILM_LIBRE]);
        return (int) $id->fetchColumn();
    }

    private function noteDeLea(): int
    {
        return (int) Database::lecture()->query('SELECT note FROM notation WHERE id = ' . self::NOTATION_DE_LEA)->fetchColumn();
    }

    /* ---------------- Lecture ---------------- */

    public function testLaListeDesFilmsEstPubliqueEtProtegeeParLesEntetesDeSecurite(): void
    {
        $r = $this->requete('GET', 'index.php');
        self::assertSame(200, $r['code']);
        self::assertStringContainsString('Casablanca', $r['corps']);
        self::assertMatchesRegularExpression("/Content-Security-Policy: default-src 'none'/i", $r['entetes']);
        self::assertMatchesRegularExpression('/X-Content-Type-Options: nosniff/i', $r['entetes']);
        self::assertMatchesRegularExpression('/X-Frame-Options: DENY/i', $r['entetes']);
        self::assertDoesNotMatchRegularExpression('/X-Powered-By/i', $r['entetes']);
    }

    public function testLesNotationsDUnFilmSontAfficheesSansEmail(): void
    {
        $r = $this->requete('GET', 'film.php?id=6');
        self::assertSame(200, $r['code']);
        self::assertStringContainsString('Léa M.', $r['corps']);
        self::assertStringNotContainsString('@example.org', $r['corps']);
    }

    public function testUnPrenomContenantDuCodeEstAfficheCommeDuTexte(): void
    {
        $corps = $this->requete('GET', 'film.php?id=3')['corps'];
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $corps);
        self::assertStringNotContainsString('<script>alert(1)', $corps);
    }

    public function testUnIdentifiantInvalideOuPiegeEstRefuse(): void
    {
        self::assertSame(400, $this->requete('GET', 'film.php?id=abc')['code']);
        self::assertSame(400, $this->requete('GET', 'film.php?id=' . rawurlencode('1 OR 1=1'))['code']);
        self::assertSame(404, $this->requete('GET', 'film.php?id=999999')['code']);
    }

    /* ---------------- Connexion ---------------- */

    public function testUneMauvaiseConnexionDonneLeMemeMessageQueLeCompteExisteOuNon(): void
    {
        $existant = $this->requete('POST', 'connexion.php', [
            'csrf' => $this->jeton('connexion.php'), 'email' => self::THEO[0], 'mot_de_passe' => 'faux',
        ]);
        $inconnu = $this->requete('POST', 'connexion.php', [
            'csrf' => $this->jeton('connexion.php'), 'email' => 'personne@example.org', 'mot_de_passe' => 'faux',
        ]);
        self::assertSame(401, $existant['code']);
        self::assertSame(401, $inconnu['code']);
        self::assertStringContainsString('Email ou mot de passe incorrect.', $existant['corps']);
        self::assertStringContainsString('Email ou mot de passe incorrect.', $inconnu['corps']);
    }

    public function testUneInjectionSqlDansLaConnexionNeConnectePersonne(): void
    {
        $r = $this->requete('POST', 'connexion.php', ['csrf' => $this->jeton('connexion.php'), 'email' => "' OR '1'='1", 'mot_de_passe' => "' OR '1'='1"]);
        self::assertSame(401, $r['code']);
        self::assertSame(303, $this->requete('GET', 'mes-notations.php')['code'], 'une page protégée doit rester inaccessible');
    }

    public function testLaConnexionChangeLIdentifiantDeSessionEtSonCookieEstProtege(): void
    {
        $avant = $this->requete('GET', 'connexion.php');
        preg_match('/notation_session=([^;]+)/', $avant['entetes'], $a);
        self::assertMatchesRegularExpression('/Set-Cookie: notation_session=[^\n]*HttpOnly/i', $avant['entetes']);
        self::assertMatchesRegularExpression('/Set-Cookie: notation_session=[^\n]*SameSite=Strict/i', $avant['entetes']);
        preg_match('/name="csrf" value="([a-f0-9]{64})"/', $avant['corps'], $j);
        $apres = $this->requete('POST', 'connexion.php', ['csrf' => $j[1], 'email' => self::THEO[0], 'mot_de_passe' => self::THEO[1]]);
        preg_match('/notation_session=([^;]+)/', $apres['entetes'], $b);
        self::assertNotEmpty($b, 'la connexion doit émettre un nouveau cookie de session');
        self::assertNotSame($a[1], $b[1]);
    }

    public function testApresCinqEchecsLaConnexionEstBloqueeMemeAvecLeBonMotDePasse(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->requete('POST', 'connexion.php', ['csrf' => $this->jeton('connexion.php'), 'email' => self::THEO[0], 'mot_de_passe' => 'faux']);
        }
        $r = $this->requete('POST', 'connexion.php', ['csrf' => $this->jeton('connexion.php'), 'email' => self::THEO[0], 'mot_de_passe' => self::THEO[1]]);
        self::assertSame(429, $r['code']);
    }

    /* ---------------- Créer ---------------- */

    public function testIlFautEtreConnectePourNoter(): void
    {
        $r = $this->requete('POST', 'noter.php', ['id_film' => '15', 'note' => '7']);
        self::assertSame(303, $r['code']);
        self::assertMatchesRegularExpression('/Location: connexion\.php/i', $r['entetes']);
    }

    public function testUnInternauteConnecteNoteUnFilm(): void
    {
        $this->connecter(self::THEO);
        self::assertSame(303, $this->noter(7));
        self::assertStringContainsString('Vous avez donné 7 / 10', $this->requete('GET', 'film.php?id=15')['corps']);
    }

    public function testUnFormulaireSansJetonOuAvecUnFauxJetonEstRefuse(): void
    {
        $this->connecter(self::THEO);
        self::assertSame(403, $this->requete('POST', 'noter.php', ['id_film' => '15', 'note' => '7'])['code']);
        self::assertSame(403, $this->requete('POST', 'noter.php', ['csrf' => str_repeat('a', 64), 'id_film' => '15', 'note' => '7'])['code']);
        self::assertSame(0, $this->idDeMaNotation(), 'aucune notation ne doit avoir été créée');
    }

    public function testUneNoteHorsEchelleOuPiegeeEstRefusee(): void
    {
        $this->connecter(self::THEO);
        self::assertSame(400, $this->noter(11));
        $r = $this->requete('POST', 'noter.php', ['csrf' => $this->jeton('film.php?id=15'), 'id_film' => '15', 'note' => '5 OR 1=1']);
        self::assertSame(400, $r['code']);
    }

    public function testNoterDeuxFoisLeMemeFilmEstRefuseAvecUnMessageClair(): void
    {
        $this->connecter(self::THEO);
        $this->noter(7);
        $this->noter(3);
        $corps = $this->requete('GET', 'mes-notations.php')['corps'];
        self::assertStringContainsString('Vous avez déjà noté ce film.', $corps);
        self::assertStringContainsString('<option value="7" selected>', $corps);
    }

    /* ---------------- Modifier ---------------- */

    public function testLAuteurModifieSaNote(): void
    {
        $this->connecter(self::THEO);
        $this->noter(7);
        $r = $this->requete('POST', 'modifier.php', ['csrf' => $this->jeton('mes-notations.php'), 'id' => (string) $this->idDeMaNotation(), 'note' => '2']);
        self::assertSame(303, $r['code']);
        self::assertStringContainsString('<option value="2" selected>', $this->requete('GET', 'mes-notations.php')['corps']);
    }

    public function testUnInternauteNePeutPasModifierLaNoteDUnAutre(): void
    {
        $this->connecter(self::THEO);
        $r = $this->requete('POST', 'modifier.php', ['csrf' => $this->jeton('mes-notations.php'), 'id' => (string) self::NOTATION_DE_LEA, 'note' => '0']);
        self::assertSame(403, $r['code']);
        self::assertSame(9, $this->noteDeLea());
    }

    /* ---------------- Supprimer ---------------- */

    public function testLAuteurSupprimeSaNotation(): void
    {
        $this->connecter(self::THEO);
        $this->noter(7);
        $r = $this->requete('POST', 'supprimer.php', ['csrf' => $this->jeton('mes-notations.php'), 'id' => (string) $this->idDeMaNotation()]);
        self::assertSame(303, $r['code']);
        self::assertSame(0, $this->idDeMaNotation());
    }

    public function testUnInternauteNePeutPasSupprimerLaNotationDUnAutre(): void
    {
        $this->connecter(self::THEO);
        $r = $this->requete('POST', 'supprimer.php', ['csrf' => $this->jeton('mes-notations.php'), 'id' => (string) self::NOTATION_DE_LEA]);
        self::assertSame(403, $r['code']);
        self::assertSame(9, $this->noteDeLea());
    }

    public function testUneSuppressionParLienGetEstRefusee(): void
    {
        $this->connecter(self::THEO);
        self::assertSame(405, $this->requete('GET', 'supprimer.php?id=' . self::NOTATION_DE_LEA)['code']);
        self::assertSame(9, $this->noteDeLea());
    }

    /* ---------------- Administrateur ---------------- */

    public function testLaModerationEstReserveeAuxAdministrateurs(): void
    {
        $this->connecter(self::THEO);
        self::assertSame(403, $this->requete('GET', 'internaute.php')['code']);
    }

    public function testUnAdministrateurSupprimeLaNotationDUnInternaute(): void
    {
        $this->connecter(self::THEO);
        $this->noter(7);
        $id = $this->idDeMaNotation();
        $this->requete('POST', 'deconnexion.php', ['csrf' => $this->jeton('mes-notations.php')]);

        $this->connecter(self::MODERATION);
        self::assertSame(200, $this->requete('GET', 'internaute.php?email=' . rawurlencode(self::THEO[0]))['code']);
        $r = $this->requete('POST', 'supprimer.php', [
            'csrf' => $this->jeton('internaute.php'), 'id' => (string) $id, 'retour' => 'internaute', 'email' => self::THEO[0],
        ]);
        self::assertSame(303, $r['code']);
        self::assertSame(0, $this->idDeMaNotation());
    }

    /* ---------------- Déconnexion ---------------- */

    public function testApresLaDeconnexionLesPagesProtegeesSontFermees(): void
    {
        $this->connecter(self::THEO);
        self::assertSame(200, $this->requete('GET', 'mes-notations.php')['code']);
        $this->requete('POST', 'deconnexion.php', ['csrf' => $this->jeton('mes-notations.php')]);
        self::assertSame(303, $this->requete('GET', 'mes-notations.php')['code']);
    }
}
