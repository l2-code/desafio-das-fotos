<?php
// Roteador do `php -S` local. Imita o .htaccess (nega nucleo.php e desafios.php) e
// serve as fontes licenciadas de FONTES_DIR, ja que elas nao estao no repositorio.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#/(nucleo|desafios)\.php$#', $path)) {
    http_response_code(403);
    return true;
}
if (preg_match('#/fonts/([A-Za-z0-9_-]+\.otf)$#', $path, $m)) {
    $arquivo = rtrim((string) getenv('FONTES_DIR'), '/') . '/' . $m[1];
    if (getenv('FONTES_DIR') && is_file($arquivo)) {
        header('Content-Type: font/otf');
        readfile($arquivo);
        return true;
    }
}
return false;
