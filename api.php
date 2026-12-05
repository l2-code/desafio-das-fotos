<?php
// API do Desafio das Fotos. Acao em ?a=, corpo em JSON nos POST.
//   POST entrar     {email}                 -> {novo:true} ou {token, ...estado}
//   POST cadastrar  {email, nome, cidade}   -> {token, novos, ...estado}
//   POST me         {token}                 -> estado
//   POST check      {token, desafio, feito} -> {liberados, ...estado}
//   GET  ranking                            -> {top, cidades, participantes, aberto, album}
//   GET  feed      ?c=cidade&de=0           -> {itens, mais, album}
// ranking, feed e me leem o album do Google Fotos depois de responder (no maximo a cada ALBUM_INTERVALO).
declare(strict_types=1);
require __DIR__ . '/nucleo.php';

try {
    $db = db();
    $a = (string) ($_GET['a'] ?? '');
    $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    if (!in_array($a, ['ranking', 'feed'], true) && !$post) {
        erro('Use POST.', 405);
    }
    $in = $post ? entrada() : [];
    if (in_array($a, ['ranking', 'feed', 'me'], true)) {
        depois_de_responder(fn () => album_sincronizar($db));
    }

    switch ($a) {
        case 'ranking':
            responder(ranking($db));

        case 'feed':
            $c = (string) ($_GET['c'] ?? '');
            $de = max(0, (int) ($_GET['de'] ?? 0));
            responder(feed($db, isset(CIDADES[$c]) ? $c : null, $de, 48) + ['album' => album_totais($db)]);

        case 'entrar':
            $p = buscar_por_email($db, email_valido($in['email'] ?? ''));
            if (!$p) {
                responder(['novo' => true]);
            }
            transacao($db, fn () => liberar_se_preciso($db, $p['id']));
            responder(['token' => $p['token']] + estado($db, $p));

        case 'cadastrar':
            $email = email_valido($in['email'] ?? '');
            $nome = nome_valido($in['nome'] ?? '');
            $cidade = cidade_valida($in['cidade'] ?? '');
            $novos = 0;
            $p = transacao($db, function () use ($db, $email, $nome, $cidade, &$novos) {
                // mesmo e-mail duas vezes (clique duplo, nova tentativa): devolve o perfil que ja existe
                $p = buscar_por_email($db, $email);
                if ($p) {
                    return $p;
                }
                $p = ['id' => bin2hex(random_bytes(5)), 'token' => bin2hex(random_bytes(16)), 'nome' => $nome, 'cidade' => $cidade];
                $db->prepare('INSERT INTO participantes (id, email, token, nome, cidade) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$p['id'], $email, $p['token'], $nome, $cidade]);
                // obrigatorios no topo, e o resto do sorteio inicial em rodizio pela sede
                $obrig = dar_obrigatorios($db, $p['id']);
                $novos = count($obrig) + count(sortear($db, $p['id'], SORTEIO_INICIAL - count($obrig), 1));
                return $p;
            });
            if ($novos) {
                // quem ja postou no album passa a contar na hora, sem esperar a proxima leitura (~0,1 s)
                vincular($db);
            }
            responder(['token' => $p['token'], 'novos' => $novos] + estado($db, $p));

        case 'me':
            $p = participante_por_token($db, $in['token'] ?? null);
            transacao($db, fn () => liberar_se_preciso($db, $p['id']));
            responder(estado($db, $p));

        case 'check':
            $p = participante_por_token($db, $in['token'] ?? null);
            if (!aberto($db)) {
                erro('Os desafios foram encerrados. Confira o ranking final!', 403);
            }
            $id = (int) ($in['desafio'] ?? 0);
            $feito = !empty($in['feito']);
            $liberados = transacao($db, function () use ($db, $p, $id, $feito) {
                $st = $db->prepare($feito
                    ? "UPDATE sorteados SET feito_em = COALESCE(feito_em, datetime('now')) WHERE participante_id = ? AND desafio_id = ?"
                    : 'UPDATE sorteados SET feito_em = NULL WHERE participante_id = ? AND desafio_id = ?');
                $st->execute([$p['id'], $id]);
                if ($st->rowCount() === 0) {
                    erro('Esse desafio não está na sua lista.', 404);
                }
                return $feito ? liberar_se_preciso($db, $p['id']) : [];
            });
            responder(['liberados' => $liberados] + estado($db, $p));

        default:
            erro('Ação desconhecida.', 404);
    }
} catch (Throwable $e) {
    error_log('[encontro2026] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    erro('Deu um problema aqui. Tente de novo em instantes.', 500);
}
