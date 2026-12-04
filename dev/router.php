<?php
// Roteador do `php -S` local. Imita o .htaccess (nega nucleo.php, desafios.php e album.php),
// serve as fontes licenciadas de FONTES_DIR, ja que elas nao estao no repositorio, e desenha
// as imagens do album de exemplo (dev/exemplo/<n>, com ou sem o "=w400-h400-c" do Google).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#/dev/exemplo/(\d+)#', $path, $m)) {
    $cor = ['#27e5bf', '#9d6bff', '#ffb547', '#ff7a7a', '#4da3ff', '#f2f3f4'][(int) $m[1] % 6];
    header('Content-Type: image/svg+xml');
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400"><rect width="400" height="400" fill="' . $cor . '"/>'
        . '<text x="200" y="250" font-size="180" text-anchor="middle" font-family="sans-serif" fill="#171b21">' . (int) $m[1] . '</text></svg>';
    return true;
}
if (preg_match('#/(nucleo|desafios|album)\.php$#', $path)) {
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
