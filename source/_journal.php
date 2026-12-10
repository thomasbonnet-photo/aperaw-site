<?php
// Apé'RAW · le journal des erreurs.
// Quand une page plante (erreur fatale, mémoire dépassée, exception), une ligne part dans
// aperaw-donnees/journal/erreurs.log, hors du site. La page de santé (/sante) les compte,
// et la surveillance prévient le bureau. Ce fichier n'est jamais servi tel quel (voir .htaccess).

if (!function_exists('journal_noter')) {

    function journal_fichier(): string
    {
        $env = getenv('APERAW_DONNEES');
        $dossier = ($env ? $env : dirname(__DIR__) . '/aperaw-donnees') . '/journal';
        return $dossier . '/erreurs.log';
    }

    /**
     * Une ligne par événement : date, niveau, page (sans les données envoyées), message court.
     * ERREUR : une page a planté (la surveillance alerte). INFO : un envoi refusé, utile pour comprendre.
     */
    function journal_noter(string $message, string $niveau = 'ERREUR'): void
    {
        $f = journal_fichier();
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0700, true);
        }
        if (is_file($f) && filesize($f) > 1024 * 1024) {  // au-delà d'1 Mo, on garde l'ancien à côté
            @rename($f, $f . '.1');
        }
        $page = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (isset($_GET['p']) && is_string($_GET['p'])) {
            $page .= '?p=' . preg_replace('/[^a-z0-9-]/', '', $_GET['p']);
        }
        $ligne = date('Y-m-d H:i:s') . ' | ' . $niveau . ' | ' . ($_SERVER['REQUEST_METHOD'] ?? 'CLI') . ' ' . $page . ' | '
            . str_replace(["\r", "\n"], ' ', mb_substr($message, 0, 500)) . "\n";
        @file_put_contents($f, $ligne, FILE_APPEND | LOCK_EX);
    }

    /** Les plantages (niveau ERREUR) des dernières $heures heures. */
    function journal_recentes(int $heures = 24): array
    {
        $f = journal_fichier();
        if (!is_file($f)) {
            return [];
        }
        $limite = date('Y-m-d H:i:s', time() - $heures * 3600);
        $lignes = [];
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
            if (substr($l, 0, 19) >= $limite && strpos($l, ' | ERREUR | ') === 19) {
                $lignes[] = $l;
            }
        }
        return $lignes;
    }

    /** Plutôt qu'une page blanche : un mot clair, et le bureau est prévenu par la surveillance. */
    function journal_page_oups(): void
    {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Oups · Apé’RAW</title>'
            . '<div style="font-family: system-ui, sans-serif; max-width: 34em; margin: 12vh auto; padding: 0 20px; line-height: 1.5">'
            . '<h1 style="font-size: 1.6em">Oups, cette page a calé.</h1><p>Le souci est noté, le bureau est prévenu. Réessaie dans un instant.</p>'
            . '<p><a href="/espace/">Espace membre</a> · <a href="/">Le site</a></p></div>';
    }

    register_shutdown_function(function () {
        $e = error_get_last();
        if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            journal_noter($e['message'] . ' (' . basename((string) $e['file']) . ':' . $e['line'] . ')');
            journal_page_oups();
        }
    });

    set_exception_handler(function (Throwable $t) {
        journal_noter(get_class($t) . ' : ' . $t->getMessage() . ' (' . basename($t->getFile()) . ':' . $t->getLine() . ')');
        journal_page_oups();
    });
}
