<?php
// Pagina de album de exemplo no formato da pagina publica do Google Fotos (bloco ds:1), para
// testar sem depender do Google. Usada por teste_album.php e por dev/rodar.sh (ALBUM_EXEMPLO=1),
// via ENCONTRO_ALBUM_ARQUIVO. Os numeros em $GLOBALS['album_exemplo_sem'] ficam fora do album.
// As imagens apontam para dev/exemplo/<n>, que o router.php local desenha.

$pessoa = fn (string $id, string $num, string $nome, string $curto) => [$id, $num, null, null, null, [$id, $num],
    null, null, null, null, null, [$nome, 1, null, $curto], ['https://lh3.googleusercontent.com/a/exemplo'], null, null, null, null, [2]];
$pessoas = [
    'ana' => $pessoa('AF1QipExemploAnaPaulaSouza000001', '100000000000000000001', 'Ana Paula Souza', 'Ana'),
    'leo' => $pessoa('AF1QipExemploLeonardoLima0000002', '100000000000000000002', 'Leonardo Lima', 'Leonardo'),
    'gabi' => $pessoa('AF1QipExemploGabrielaRocha000003', '100000000000000000003', 'Gabriela Rocha', 'Gabriela'),
    'bia' => $pessoa('AF1QipExemploAnaBeatriz000000004', '100000000000000000004', 'Ana Beatriz', 'Ana'),
    'vis' => $pessoa('AF1QipExemploVisitante0000000005', '100000000000000000005', 'Visitante Externo', 'Visitante'),
];
$base = 'http://127.0.0.1:8032/fotos-encontro-2026/dev/exemplo/';
// Layout real (04/12/2026): [id, [url, w, h, ...], tirada_em, chave, fuso, adicionada_em, [quem postou], [...], 2, {metadados}].
// Fotos tiradas em ordem inversa a de entrada no album, para o teste ver que o feed segue a entrada.
$item = fn (int $n, string $quem, bool $video) => ["AF1QipItemExemplo$n",
    [$base . $n, 1600, 1200, null, null, null, null, null, [null, null, 14], [1000000], null, [[null, null, 1, 1]]],
    1796000000000 - $n * 60000, "dedup$n", -10800000, 1796500000000 + $n * 60000, [$pessoas[$quem][0]],
    [[2], [31, 0, 1]], 2, $video ? ['15' => 1, '76647426' => [null, null, [4200]]] : ['15' => 1, '146008172' => [null, 2671]]];

$sem = $GLOBALS['album_exemplo_sem'] ?? [];
$itens = [];
foreach ([[1, 'ana', false], [2, 'ana', true], [3, 'leo', false], [4, 'gabi', false], [5, 'bia', false], [6, 'vis', false]] as [$n, $quem, $video]) {
    if (!in_array($n, $sem, true)) {
        $itens[] = $item($n, $quem, $video);
    }
}
$info = array_fill(0, 36, null);
$info[0] = 'AF1QipAlbumExemplo';
$info[1] = 'Encontro L2 · álbum de exemplo';
$info[5] = $pessoas['ana'];
$info[9] = array_values($pessoas);

return "<!doctype html><html><body><script nonce=\"x\">AF_initDataCallback({key: 'ds:1', hash: '2', data:"
    . json_encode([null, $itens, '', $info, null, 0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    . ", sideChannel: {}});</script></body></html>";
