<?php
/**
 * Hermes (PHP) — Tests i18n serveur (PHP, zéro dépendance)
 * ---------------------------------------------------------
 * Vérifie :
 * 1. Lang::detect() — paramètre lang > Accept-Language (q-weights,
 *    préfixe 2 lettres) > repli français ; valeurs inconnues ignorées.
 * 2. Lang::t() — traduction, interpolation {var}, repli fr puis clé.
 * 3. Lang::existe() — présence d'une clé.
 * 4. Parité des dictionnaires fr/en/ru : mêmes clés, valeurs non
 *    vides, variables d'interpolation identiques clé par clé.
 * 5. Toutes les clés Lang::t('...') appelées dans lib/*.php et
 *    index.php existent dans les 3 dictionnaires (y compris les
 *    préfixes dynamiques tools.day.* / tools.month.* /
 *    tools.weather_code_*).
 *
 * Usage : php tests/test_lang.php
 */

declare(strict_types=1);

require __DIR__ . '/../lib/Lang.php';

use Hermes\Lang;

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
// 1. Détection de la locale
// ----------------------------------------------------------------------
section('Lang::detect()');

ok(Lang::detect('en', null) === 'en', "paramètre 'en' → en");
ok(Lang::detect('ru', 'fr-FR') === 'ru', "paramètre 'ru' (prioritaire sur Accept-Language fr-FR) → ru");
ok(Lang::detect('fr-FR', null) === 'fr', "paramètre 'fr-FR' (préfixe 2 lettres) → fr");
ok(Lang::detect(' EN ', null) === 'en', "paramètre ' EN ' (trim + minuscules) → en");
ok(Lang::detect('de', null) === 'fr', "paramètre inconnu 'de' → repli fr");
ok(Lang::detect('', null) === 'fr', "paramètre vide → repli fr");
ok(Lang::detect(null, null) === 'fr', "aucun indice → repli fr");
ok(Lang::detect(null, '') === 'fr', "Accept-Language vide → repli fr");
ok(Lang::detect(null, 'ru-RU') === 'ru', "Accept-Language 'ru-RU' (préfixe) → ru");
ok(Lang::detect(null, 'en-US,en;q=0.9,fr;q=0.8') === 'en', "Accept-Language 'en-US,en;q=0.9,fr;q=0.8' → en");
ok(Lang::detect(null, 'fr;q=0.5,en;q=0.9') === 'en', "Accept-Language 'fr;q=0.5,en;q=0.9' (q-weights) → en");
ok(Lang::detect(null, 'de-DE,de;q=0.9,ru;q=0.8') === 'ru', "Accept-Language sans langues supportées sauf ru → ru");
ok(Lang::detect(null, 'de-DE,de;q=0.9') === 'fr', "Accept-Language sans langue supportée → repli fr");
ok(Lang::detect(null, '*') === 'fr', "Accept-Language '*' ignoré → repli fr");
ok(Lang::detect('xx', 'ru-RU,fr;q=0.9') === 'ru', "paramètre invalide → Accept-Language 'ru-RU,fr;q=0.9' → ru");

Lang::setLocale('de');
ok(Lang::locale() === 'fr', "setLocale('de') inconnu → repli fr");
Lang::setLocale('RU');
ok(Lang::locale() === 'ru', "setLocale('RU') (majuscules) → ru");

// ----------------------------------------------------------------------
// 2. Lang::t() — traduction et interpolation
// ----------------------------------------------------------------------
section('Lang::t()');

Lang::setLocale('fr');
ok(Lang::t('conv.new') === 'Nouvelle conversation', "fr : conv.nouvelle");
Lang::setLocale('en');
ok(Lang::t('conv.new') === 'New conversation', "en : conv.nouvelle");
Lang::setLocale('ru');
ok(Lang::t('conv.new') === 'Новая беседа', "ru : conv.nouvelle");

Lang::setLocale('en');
ok(
    Lang::t('api.unknown_route', ['methode' => 'GET', 'path' => '/api/x']) === 'Unknown route: GET /api/x',
    'interpolation {methode} {path}'
);
Lang::setLocale('ru');
ok(
    Lang::t('tools.weather_city_not_found', ['ville' => 'Atlantis']) === 'Извините, город « Atlantis » не найден.',
    'interpolation {ville}'
);
ok(
    Lang::t('tools.date_format', ['jour' => 'понедельник', 'jour_num' => '28', 'mois' => 'ноябрь', 'annee' => '2026', 'heure' => '14:30'])
        === 'Дата: понедельник 28 ноябрь 2026 — Время: 14:30',
    'interpolation multi-variables (date_format)'
);

// Clé inexistante → la clé elle-même (repli final).
ok(Lang::t('cle.inexistante') === 'cle.inexistante', 'clé inexistante → retour de la clé');

// Repli fr quand la clé manque dans la locale courante.
$ref = new ReflectionClass(Lang::class);
$prop = $ref->getProperty('dictionnaires');
$prop->setAccessible(true);
$dicts = $prop->getValue();
unset($dicts['en']['conv.new']);
$prop->setValue(null, $dicts);
Lang::setLocale('en');
ok(Lang::t('conv.new') === 'Nouvelle conversation', "repli fr quand la clé manque en 'en'");
$prop->setValue(null, null); // force le rechargement des dictionnaires

// ----------------------------------------------------------------------
// 3. Lang::existe()
// ----------------------------------------------------------------------
section('Lang::existe()');

ok(Lang::existe('conv.new') === true, "existe('conv.new')");
ok(Lang::existe('tools.weather_code_95') === true, "existe('tools.weather_code_95')");
ok(Lang::existe('cle.inexistante') === false, "existe('cle.inexistante') = false");

// ----------------------------------------------------------------------
// 4. Parité des dictionnaires
// ----------------------------------------------------------------------
section('Parité des dictionnaires fr/en/ru');

$ref = new ReflectionClass(Lang::class);
$prop = $ref->getProperty('dictionnaires');
$prop->setAccessible(true);
$prop->setValue(null, null); // force le rechargement des dictionnaires
Lang::existe('conv.new'); // déclenche le chargement lazy
$dicts = $prop->getValue();

$clesFr = array_keys($dicts['fr']);
ok(count($clesFr) >= 290, 'fr : ' . count($clesFr) . ' clés (≥ 290)');
ok(Lang::SUPPORTED === ['fr', 'en', 'ru'], "SUPPORTED = ['fr','en','ru']");

foreach (['en', 'ru'] as $loc) {
    $autres = array_keys($dicts[$loc]);
    $manquantes = array_diff($clesFr, $autres);
    $enTrop = array_diff($autres, $clesFr);
    ok($manquantes === [], "$loc : aucune clé manquante" . ($manquantes === [] ? '' : ' → ' . implode(', ', $manquantes)));
    ok($enTrop === [], "$loc : aucune clé en trop" . ($enTrop === [] ? '' : ' → ' . implode(', ', $enTrop)));
}

// Valeurs non vides.
foreach (Lang::SUPPORTED as $loc) {
    $vides = array_keys(array_filter($dicts[$loc], static fn ($v) => trim($v) === ''));
    ok($vides === [], "$loc : aucune valeur vide" . ($vides === [] ? '' : ' → ' . implode(', ', $vides)));
}

// Variables d'interpolation identiques clé par clé.
$varsParLocale = [];
foreach (Lang::SUPPORTED as $loc) {
    foreach ($dicts[$loc] as $cle => $valeur) {
        preg_match_all('/\{([a-z_]+)\}/', $valeur, $m);
        $varsParLocale[$loc][$cle] = implode(',', array_unique($m[1]));
    }
}
$ecarts = [];
foreach ($varsParLocale['fr'] as $cle => $v) {
    if (($varsParLocale['en'][$cle] ?? null) !== $v) {
        $ecarts[] = "en/$cle";
    }
    if (($varsParLocale['ru'][$cle] ?? null) !== $v) {
        $ecarts[] = "ru/$cle";
    }
}
ok($ecarts === [], 'variables {var} identiques clé par clé' . ($ecarts === [] ? '' : ' → ' . implode(', ', $ecarts)));

// Marqueur interne ffmpeg.timeout : identique dans les 3 locales.
ok(
    $dicts['fr']['ffmpeg.timeout'] === 'timeout ffmpeg'
        && $dicts['en']['ffmpeg.timeout'] === 'timeout ffmpeg'
        && $dicts['ru']['ffmpeg.timeout'] === 'timeout ffmpeg',
    "ffmpeg.timeout = 'timeout ffmpeg' dans les 3 locales (marqueur interne)"
);

// ----------------------------------------------------------------------
// 5. Toutes les clés appelées dans le code existent
// ----------------------------------------------------------------------
section('Clés Lang::t() appelées dans lib/*.php et index.php');

$racine = dirname(__DIR__);
$fichiers = glob($racine . '/lib/*.php') ?: [];
$fichiers[] = $racine . '/index.php';
$clesStatiques = [];
$prefixes = [];
foreach ($fichiers as $fichier) {
    if (str_ends_with($fichier, '/Lang.php')) {
        continue;
    }
    $code = (string) file_get_contents($fichier);
    // Appels statiques : Lang::t('cle')
    if (preg_match_all('/Lang::t\(\'([^\']+)\'\)/', $code, $m)) {
        foreach ($m[1] as $cle) {
            if (str_ends_with($cle, '.')) {
                $prefixes[$cle] = true;
            } else {
                $clesStatiques[$cle] = true;
            }
        }
    }
    // Appels dynamiques : Lang::t('prefixe.' . $variable)
    if (preg_match_all('/Lang::t\(\'([^\']+)\'\s*\./', $code, $m)) {
        foreach ($m[1] as $prefixe) {
            $prefixes[$prefixe] = true;
        }
    }
}
$clesStatiques = array_keys($clesStatiques);
sort($clesStatiques);
ok(count($clesStatiques) > 0, count($clesStatiques) . ' clés statiques trouvées dans le code');

$manquantes = array_values(array_filter(
    $clesStatiques,
    static fn (string $cle): bool => !array_key_exists($cle, $dicts['fr'])
        || !array_key_exists($cle, $dicts['en'])
        || !array_key_exists($cle, $dicts['ru'])
));
ok($manquantes === [], 'toutes les clés statiques existent dans les 3 dictionnaires'
    . ($manquantes === [] ? '' : ' → ' . implode(', ', $manquantes)));

// Préfixes dynamiques : au moins une clé par préfixe.
foreach (array_keys($prefixes) as $prefixe) {
    $trouvees = array_filter($clesFr, static fn (string $c): bool => str_starts_with($c, $prefixe));
    ok($trouvees !== [], "préfixe '$prefixe' : " . count($trouvees) . ' clés');
}

// Codes météo open-meteo connus (clés dynamiques tools.weather_code_N).
$codesMeteo = [0, 1, 2, 3, 45, 48, 51, 61, 63, 65, 71, 95];
$codesManquants = array_values(array_filter(
    $codesMeteo,
    static fn (int $n): bool => !array_key_exists("tools.weather_code_$n", $dicts['fr'])
        || !array_key_exists("tools.weather_code_$n", $dicts['en'])
        || !array_key_exists("tools.weather_code_$n", $dicts['ru'])
));
ok($codesManquants === [], '12 codes météo tools.weather_code_* présents dans les 3 dictionnaires'
    . ($codesManquants === [] ? '' : ' → ' . implode(', ', array_map('strval', $codesManquants))));

// Jours et mois (7 + 12 clés).
$jours = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
$mois = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
$jourManquant = array_values(array_filter($jours, static fn (string $j): bool => !array_key_exists("tools.day.$j", $dicts['fr'])));
$moisManquant = array_values(array_filter($mois, static fn (string $m): bool => !array_key_exists("tools.month.$m", $dicts['fr'])));
ok($jourManquant === [] && $moisManquant === [], '7 jours + 12 mois présents'
    . ($jourManquant === [] && $moisManquant === [] ? '' : ' → ' . implode(', ', array_merge($jourManquant, $moisManquant))));

// ----------------------------------------------------------------------
// Résumé
// ----------------------------------------------------------------------
echo "\n";
if ($echecs === 0) {
    echo "✅ Lang : tous les tests passent.\n";
    exit(0);
}
echo "❌ Lang : $echecs échec(s).\n";
exit(1);
