<?php
// Testes do album: semelhanca de nomes, leitura do album de exemplo (sem Google), vinculos,
// contagens, feed e vinculo manual. Banco temporario proprio.
//   docker run --rm -v "$PWD:/app:ro" php:8.2-cli php /app/testes/teste_album.php
declare(strict_types=1);

putenv('ENCONTRO_DADOS=' . sys_get_temp_dir() . '/encontro-teste-' . getmypid());
putenv('ENCONTRO_ALBUM_ARQUIVO=' . __DIR__ . '/album_exemplo.php');
require __DIR__ . '/../nucleo.php';

$ok = 0;
$falhas = [];
function chk(bool $cond, string $nome): void
{
    global $ok, $falhas;
    if ($cond) {
        $ok++;
    } else {
        $falhas[] = $nome;
        echo "FALHOU: $nome\n";
    }
}

// ---------------------------------------------------------------- semelhanca, sem banco
$nota = fn (string $google, string $nome, string $email) => nota_vinculo(palavras($google), $nome, $email);
chk($nota('Leroi Oliveira', 'Leroi', 'leroi.oliveira@l2code.com.br') >= 1, 'nome e e-mail batem');
chk($nota('Leroi Oliveira', 'Lê', 'loliveira@exemplo.com') >= VINCULO_MINIMO, 'inicial + sobrenome no e-mail');
chk($nota('Leroi Oliveira', 'Leroi', 'leroioliveira90@exemplo.com') >= VINCULO_MINIMO, 'e-mail sem separador e com numeros');
chk($nota('Leonardo Lima', 'Leo', 'xyz123@exemplo.com') >= VINCULO_MINIMO, 'apelido pelo comeco do nome');
chk($nota('Gabriela Rocha', 'Gabi', 'gabi.rocha@exemplo.com') >= VINCULO_MINIMO, 'gabi/gabriela + sobrenome');
chk($nota('Luiz Henrique', 'Luis Henrique', 'lh@exemplo.com') >= VINCULO_MINIMO, 'erro de digitacao');
chk($nota('José da Conceição', 'jose conceicao', 'jc@exemplo.com') >= VINCULO_MINIMO, 'acentos e "da"');
chk($nota('Leroi Oliveira', 'Leroi', 'comercial@exemplo.com') >= VINCULO_MINIMO, 'e-mail generico nao atrapalha');
chk($nota('Leonardo Lima', 'Leo', 'leonardo.lima.costa@exemplo.com') >= VINCULO_MINIMO, 'sobrenome a mais no e-mail');
chk($nota('Ana Beatriz', 'Ana', 'ana.souza@exemplo.com') < VINCULO_MINIMO, 'mesmo nome, outro sobrenome no e-mail');
chk($nota('Ana Beatriz', 'Ana Souza', 'contato@exemplo.com') < VINCULO_MINIMO, 'outro sobrenome no nome');
chk($nota('Marcos Silva', 'Pedro', 'pedro@exemplo.com') < 0.3, 'pessoas diferentes');

// ---------------------------------------------------------------- album de exemplo de ponta a ponta
$db = db();
$ins = $db->prepare('INSERT INTO participantes (id, email, token, nome, cidade) VALUES (?, ?, ?, ?, ?)');
foreach ([['p1', 'ana.souza@exemplo.com', 'Ana', 'pelotas'], ['p2', 'leonardo.lima@exemplo.com', 'Leo', 'poa'],
          ['p3', 'grocha@exemplo.com', 'Gabi Rocha', 'sp'], ['p4', 'bia@exemplo.com', 'Bia', 'sp']] as [$id, $email, $nome, $cidade]) {
    $ins->execute([$id, $email, bin2hex(random_bytes(16)), $nome, $cidade]);
}
chk(album_sincronizar($db, true) === null, 'le o album de exemplo');
$vinc = fn () => $db->query('SELECT contribuidor, participante_id FROM vinculos')->fetchAll(PDO::FETCH_KEY_PAIR);
$v = $vinc();
chk(($v['AF1QipExemploAnaPaulaSouza000001'] ?? null) === 'p1', 'Ana Paula Souza -> Ana (ana.souza)');
chk(($v['AF1QipExemploLeonardoLima0000002'] ?? null) === 'p2', 'Leonardo Lima -> Leo');
chk(($v['AF1QipExemploGabrielaRocha000003'] ?? null) === 'p3', 'Gabriela Rocha -> Gabi Rocha (grocha)');
chk(!isset($v['AF1QipExemploAnaBeatriz000000004']), 'Ana Beatriz fica sem vinculo (a Ana do cadastro e outra)');
chk(!isset($v['AF1QipExemploVisitante0000000005']), 'quem nao se cadastrou fica sem vinculo');

$m = midias_por_participante($db);
chk(($m['p1'] ?? null) === ['fotos' => 1, 'videos' => 1], 'Ana: 1 foto e 1 video');
chk(($m['p2']['fotos'] ?? 0) === 1 && ($m['p3']['fotos'] ?? 0) === 1 && !isset($m['p4']), 'contagem por pessoa');
$t = album_totais($db);
chk($t['fotos'] === 5 && $t['videos'] === 1 && $t['sem_vinculo'] === 2, 'totais do album');
$cid = array_column(ranking($db)['cidades'], null, 'cidade');
chk($cid['pelotas']['fotos'] === 1 && $cid['pelotas']['videos'] === 1 && $cid['poa']['fotos'] === 1 && $cid['sp']['fotos'] === 1 && !isset($cid['online']), 'contagem por sede (sem Online)');
$p1 = $db->query("SELECT * FROM participantes WHERE id = 'p1'")->fetch();
chk(estado($db, $p1)['midias'] === ['fotos' => 1, 'videos' => 1], 'estado traz as midias da pessoa');

$f = feed($db, null, 0, 48);
chk(count($f['itens']) === 6 && !$f['mais'], 'feed com tudo');
chk($f['itens'][0]['id'] === 'AF1QipItemExemplo6', 'feed: mais novo primeiro');
$porId = array_column($f['itens'], null, 'id');
chk($porId['AF1QipItemExemplo1']['autor'] === 'Ana' && $porId['AF1QipItemExemplo1']['cidade'] === 'pelotas', 'feed: autor pelo cadastro');
chk($porId['AF1QipItemExemplo6']['autor'] === 'Visitante' && $porId['AF1QipItemExemplo6']['cidade'] === null, 'feed: sem cadastro mostra o primeiro nome do Google');
chk($porId['AF1QipItemExemplo2']['video'] === true && $porId['AF1QipItemExemplo1']['video'] === false, 'feed: video marcado');
chk(count(feed($db, 'pelotas', 0, 48)['itens']) === 2, 'feed: filtro por sede');
$pag = feed($db, null, 0, 4);
chk(count($pag['itens']) === 4 && $pag['mais'] && count(feed($db, null, 4, 4)['itens']) === 2, 'feed: paginas');

// vinculo manual pelo painel
vincular_manual($db, 'AF1QipExemploAnaBeatriz000000004', 'p4');
chk((midias_por_participante($db)['p4']['fotos'] ?? 0) === 1, 'manual: Ana Beatriz -> Bia');
vincular_manual($db, 'AF1QipExemploLeonardoLima0000002', '');
chk(!isset(midias_por_participante($db)['p2']), 'manual: ninguem');
vincular_manual($db, 'AF1QipExemploLeonardoLima0000002', null);
chk(($vinc()['AF1QipExemploLeonardoLima0000002'] ?? null) === 'p2', 'manual: volta ao automatico');
album_sincronizar($db, true);
chk(($vinc()['AF1QipExemploAnaBeatriz000000004'] ?? null) === 'p4', 'manual continua depois de reler');

// item apagado do album some; leitura antes do intervalo nao refaz nada
$GLOBALS['album_exemplo_sem'] = [6];
album_sincronizar($db, true);
chk(album_totais($db)['fotos'] === 4, 'item apagado sai do banco');
$GLOBALS['album_exemplo_sem'] = [5, 6];
chk(album_sincronizar($db) === null && album_totais($db)['fotos'] === 4, 'respeita o intervalo entre leituras');

// erro de leitura fica registrado e nao derruba nada
putenv('ENCONTRO_ALBUM_ARQUIVO=' . __DIR__ . '/../index.html');
chk(album_sincronizar($db, true) !== null && get_config($db, 'album_erro', '') !== '', 'pagina estranha vira erro registrado');
chk(album_totais($db)['fotos'] === 4, 'erro nao apaga o que ja foi lido');

echo "$ok ok, " . count($falhas) . " falhas\n";
exit($falhas ? 1 : 0);
