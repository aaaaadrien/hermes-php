<?php
/**
 * Hermes (PHP) — Tests du partage de conversations (PHP, zéro dépendance)
 * ---------------------------------------------------------
 * Vérifie la couche Shares (base SQLite de test temporaire, jamais
 * la vraie data/hermes.db) :
 * 1. create() — token 128 bits, 1 partage actif par conversation,
 *    propriétaire uniquement.
 * 2. get() — partage actif ou null.
 * 3. revoke() — révocation soft, immédiate, récréation possible.
 * 4. loadByToken() — payload lecture seule : pas d'audio_b64,
 *    pas d'amphore_id, pas d'identité du propriétaire ; token
 *    malformé / inconnu / révoqué → null.
 * 5. Cascade : suppression de la conversation → partage mort.
 *
 * Usage : php tests/test_shares.php
 */

declare(strict_types=1);

// Base de test isolée (temporaire, supprimée à la fin).
$testDir = sys_get_temp_dir() . '/hermes_test_shares_' . getmypid();
define('HERMES_DATA_DIR', $testDir . '/data');

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'Hermes\\')) {
        $fichier = __DIR__ . '/../lib/' . str_replace('\\', '/', substr($class, 6)) . '.php';
        if (is_file($fichier)) {
            require $fichier;
        }
    }
});

register_shutdown_function(function () use ($testDir): void {
    // Suppression récursive du répertoire de test.
    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($testDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iter as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($testDir);
});

use Hermes\Auth;
use Hermes\Conversations;
use Hermes\Database;
use Hermes\Shares;

$echecs = 0;
function ok(bool $cond, string $msg): void
{
    global $echecs;
    if ($cond) {
        echo "  OK   $msg\n";
    } else {
        $echecs++;
        echo "  FAIL $msg\n";
    }
}
function section(string $titre): void
{
    echo "\n== $titre ==\n";
}

// ----------------------------------------------------------------------
// Préparation : 2 utilisateurs, 1 conversation avec des messages
// ----------------------------------------------------------------------
section('Préparation');

[$okA,] = Auth::createAccount('alice', 'password123');
[$okB,] = Auth::createAccount('bob', 'password456');
ok($okA && $okB, 'comptes alice et bob créés');

$con = Database::pdo();
$stmt = $con->prepare("SELECT id FROM users WHERE username = ?");
$stmt->execute(['alice']);
$aliceId = (int) $stmt->fetch()['id'];
$stmt->execute(['bob']);
$bobId = (int) $stmt->fetch()['id'];

$convA = Conversations::create($aliceId, 'Partage test', 'amphore-1');
Conversations::addMessage($convA, $aliceId, 'user', 'Bonjour, partage-moi ça', [
    ['nom' => 'rapport.pdf', 'type' => 'fichier', 'taille' => 1234],
]);
Conversations::addMessage($convA, $aliceId, 'assistant', 'Voilà le **résultat**.', [], 'QUVOJ2NJT0U=', '{"duree_ms": 42}');
$convB = Conversations::create($bobId, 'Conversation de bob');
ok($convA > 0 && $convB > 0, 'conversations créées (A=' . $convA . ', B=' . $convB . ')');

// ----------------------------------------------------------------------
// 1. create()
// ----------------------------------------------------------------------
section('Shares::create()');

[$ok, $msg, $token] = Shares::create($convA, $aliceId);
ok($ok, 'création réussie (' . $msg . ')');
ok(preg_match(Shares::TOKEN_REGEX, $token) === 1, 'token = 32 caractères hex minuscules');

[$ok2, $msg2,] = Shares::create($convA, $aliceId);
ok(!$ok2, 'deuxième création refusée (déjà partagé)');
ok($msg2 === 'Cette conversation est déjà partagée.', 'message déjà partagé');

[$ok3, $msg3,] = Shares::create($convB, $aliceId);
ok(!$ok3, 'création sur la conversation d\'un autre utilisateur refusée');

// ----------------------------------------------------------------------
// 2. get()
// ----------------------------------------------------------------------
section('Shares::get()');

$partage = Shares::get($convA, $aliceId);
ok($partage !== null && $partage['token'] === $token, 'get() renvoie le token actif');
ok(Shares::get($convA, $bobId) === null, 'get() null pour un autre utilisateur');
ok(Shares::get(999999, $aliceId) === null, 'get() null pour une conversation inexistante');

// ----------------------------------------------------------------------
// 3. loadByToken()
// ----------------------------------------------------------------------
section('Shares::loadByToken()');

$donnees = Shares::loadByToken($token);
ok($donnees !== null, 'chargement par token valide');
if ($donnees !== null) {
    ok($donnees['title'] === 'Partage test', 'titre correct');
    ok(count($donnees['messages']) === 2, '2 messages');
    ok($donnees['messages'][0]['role'] === 'user' && $donnees['messages'][1]['role'] === 'assistant', 'rôles et ordre corrects');
    ok($donnees['messages'][0]['attachments'] === [['nom' => 'rapport.pdf', 'type' => 'fichier', 'taille' => 1234]], 'pièces jointes mappées en "attachments"');
    ok($donnees['messages'][1]['meta'] === ['duree_ms' => 42], 'meta conservée');
    $brut = json_encode($donnees, JSON_UNESCAPED_UNICODE);
    ok(!str_contains($brut, 'audio_b64') && !str_contains($brut, 'QUVOJ2NJT0U='), 'pas de audio_b64 dans le payload');
    ok(!str_contains($brut, 'amphore') && !str_contains($brut, 'alice') && !str_contains($brut, 'owner'), 'pas de amphore_id / propriétaire');
}

ok(Shares::loadByToken(strtoupper($token)) === null, 'token en majuscules → null');
ok(Shares::loadByToken(substr($token, 0, 31)) === null, 'token trop court → null');
ok(Shares::loadByToken('') === null, 'token vide → null');
ok(Shares::loadByToken('g'.substr($token, 1)) === null, 'token non hexadécimal → null');
ok(Shares::loadByToken(bin2hex(random_bytes(16))) === null, 'token inconnu (format valide) → null');

// ----------------------------------------------------------------------
// 4. revoke()
// ----------------------------------------------------------------------
section('Shares::revoke()');

[$ok, $msg] = Shares::revoke($convA, $aliceId);
ok($ok, 'révocation réussie (' . $msg . ')');
ok(Shares::loadByToken($token) === null, 'token révoqué → plus accessible');
ok(Shares::get($convA, $aliceId) === null, 'get() null après révocation');

[$ok2, $msg2] = Shares::revoke($convA, $aliceId);
ok(!$ok2, 'deuxième révocation refusée (plus de partage actif)');

[$ok3,] = Shares::revoke($convA, $bobId);
ok(!$ok3, 'révocation par un autre utilisateur refusée');

// Récréation après révocation : nouveau token.
[$ok4, , $token2] = Shares::create($convA, $aliceId);
ok($ok4 && $token2 !== '' && $token2 !== $token, 'récréation possible avec un nouveau token');
ok(Shares::loadByToken($token) === null && Shares::loadByToken($token2) !== null, 'ancien token mort, nouveau token vivant');

// ----------------------------------------------------------------------
// 5. Cascade : suppression de la conversation
// ----------------------------------------------------------------------
section('Cascade (suppression de la conversation)');

Conversations::delete($convA, $aliceId);
ok(Shares::loadByToken($token2) === null, 'conversation supprimée → partage inaccessible');
$row = $con->query("SELECT COUNT(*) AS n FROM shares WHERE conversation_id = " . $convA . " AND revoked_at IS NULL")->fetch();
ok((int) $row['n'] === 0, 'partage actif supprimé en cascade');

// ----------------------------------------------------------------------
echo "\n" . ($echecs === 0 ? '✅ Tous les tests sont passés.' : "❌ $echecs échec(s).") . "\n";
exit($echecs === 0 ? 0 : 1);
