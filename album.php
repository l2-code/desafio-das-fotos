<?php
// Album compartilhado do Google Fotos: le a pagina publica do link de compartilhamento (a
// mesma que qualquer visitante ve), guarda fotos e videos no banco, liga cada perfil do Google
// a um cadastro por semelhanca de nome e e-mail e monta o feed e as contagens.
// A API oficial do Google Fotos nao le albuns criados fora do proprio app, por isso a pagina.
// A pagina traz so o primeiro lote de itens: com o album ordenado por "adicionadas
// recentemente", cada leitura pega as novas e o banco guarda tudo o que ja foi visto.
// Usado por nucleo.php. Nao tem saida propria.
declare(strict_types=1);

const ALBUM_INTERVALO = 30;    // segundos entre leituras do album (com POLL_MS de 30 s, foto nova em ate 1 min)
const VINCULO_MINIMO = 0.72;   // nota minima para ligar um perfil do Google a um cadastro
const VINCULO_FOLGA = 0.05;    // 2o candidato a menos que isso do 1o: empate, fica sem vinculo
const NAVEGADOR = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
const ACENTOS = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
    'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
    'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ý' => 'y', 'ÿ' => 'y'];
const SEM_PESO = ['de', 'da', 'do', 'das', 'dos', 'di', 'du', 'del', 'e'];

// ---------------------------------------------------------------- leitura

/** GET sem seguir redirecionamento. Devolve [status, corpo, destino]. */
function baixar_url(string $url, bool $navegador): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_ENCODING => '',
        CURLOPT_HTTPHEADER => ['Accept-Language: pt-BR,pt;q=0.9'],
    ] + ($navegador ? [CURLOPT_USERAGENT => NAVEGADOR] : []));
    $corpo = curl_exec($ch);
    if ($corpo === false) {
        throw new RuntimeException('Sem resposta do Google Fotos: ' . curl_error($ch));
    }
    return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string) $corpo, (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL)];
}

/** Link completo do album (photos.google.com/share/<id>?key=<chave>), resolvido uma vez a partir de ALBUM_URL. */
function album_link(PDO $db): string
{
    $link = get_config($db, 'album_link', '');
    if ($link !== '' && get_config($db, 'album_link_de', '') === ALBUM_URL) {
        return $link;
    }
    $link = ALBUM_URL;
    for ($i = 0; $i < 4 && !str_starts_with($link, 'https://photos.google.com/share/'); $i++) {
        // sem cara de navegador o link curto responde com redirecionamento direto
        [$status, , $destino] = baixar_url($link, false);
        if ($status < 300 || $status >= 400 || $destino === '') {
            throw new RuntimeException("O link do álbum não redirecionou (HTTP $status).");
        }
        $link = $destino;
    }
    if (!preg_match('#^https://photos\.google\.com/share/[A-Za-z0-9_-]+\?key=[A-Za-z0-9_-]+$#', $link)) {
        throw new RuntimeException('O link do álbum não leva a um álbum compartilhado.');
    }
    set_config($db, 'album_link', $link);
    set_config($db, 'album_link_de', ALBUM_URL);
    return $link;
}

function album_html(PDO $db): string
{
    $arquivo = getenv('ENCONTRO_ALBUM_ARQUIVO'); // testes: pagina salva (ou .php que a monta) em vez do Google
    if ($arquivo) {
        return str_ends_with($arquivo, '.php') ? (string) require $arquivo : (string) file_get_contents($arquivo);
    }
    [$status, $html] = baixar_url(album_link($db), true);
    if ($status !== 200) {
        throw new RuntimeException("O Google Fotos respondeu HTTP $status.");
    }
    return $html;
}

/** Tira da pagina o bloco de dados do album: pessoas, itens e se veio o album inteiro. */
function album_extrair(string $html): array
{
    $ini = strpos($html, "AF_initDataCallback({key: 'ds:1'");
    $dados = $ini === false ? false : strpos($html, 'data:', $ini);
    $fim = $dados === false ? false : strpos($html, ', sideChannel: {}});', $dados);
    if ($fim === false) {
        throw new RuntimeException('A página do álbum mudou de formato (sem ds:1).');
    }
    $d = json_decode(substr($html, $dados + 5, $fim - $dados - 5), true, 1024);
    if (!is_array($d) || !is_array($d[3] ?? null)) {
        throw new RuntimeException('A página do álbum mudou de formato (JSON).');
    }
    $info = $d[3];

    // dono (info[5]) e quem ja entrou no album (info[9]): [id, id numerico, ..., [nome, _, _, primeiro nome], [foto]]
    $pessoas = [];
    foreach (array_merge([$info[5] ?? null], is_array($info[9] ?? null) ? $info[9] : []) as $c) {
        if (is_array($c) && is_string($c[0] ?? null) && $c[0] !== '') {
            $pessoas[$c[0]] = [
                'id' => $c[0],
                'numero' => is_string($c[1] ?? null) ? $c[1] : '',
                'nome' => (string) ($c[11][0] ?? ''),
                'curto' => (string) ($c[11][3] ?? ''),
                'avatar' => (string) ($c[12][0] ?? ''),
            ];
        }
    }
    $chaves = [];
    foreach ($pessoas as $p) {
        $chaves[$p['id']] = $p['id'];
        if ($p['numero'] !== '') {
            $chaves[$p['numero']] = $p['id'];
        }
    }

    // itens (formato visto em 04/12/2026): [id, [url, largura, altura, ...], tirada_em (ms), chave,
    // fuso, adicionada_em (ms), [id de quem postou], ..., {metadados}]
    $itens = [];
    foreach (is_array($d[1] ?? null) ? $d[1] : [] as $e) {
        if (is_array($e) && is_string($e[0] ?? null) && is_string($e[1][0] ?? null)) {
            $itens[] = [
                'id' => $e[0],
                'url' => $e[1][0],
                'largura' => (int) ($e[1][1] ?? 0),
                'altura' => (int) ($e[1][2] ?? 0),
                'tirada_em' => is_numeric($e[2] ?? null) ? (int) $e[2] : 0,
                'adicionado_em' => is_numeric($e[5] ?? null) ? (int) $e[5] : 0,
                'video' => album_e_video($e) ? 1 : 0,
                'contribuidor' => $chaves[$e[6][0] ?? ''] ?? album_dono($e, $chaves),
            ];
        }
    }
    return ['titulo' => (string) ($info[1] ?? ''), 'pessoas' => $pessoas, 'itens' => $itens, 'completo' => empty($d[2])];
}

/** Quem postou, se nao estiver no lugar de sempre (item[6]): o id da pessoa em qualquer ponto do item. */
function album_dono(array $e, array $chaves): ?string
{
    $achado = null;
    array_walk_recursive($e, function ($v) use ($chaves, &$achado) {
        if ($achado === null && is_string($v) && isset($chaves[$v])) {
            $achado = $chaves[$v];
        }
    });
    return $achado;
}

/**
 * Videos trazem um bloco proprio de metadados (chave 76647426: duracao, tamanho). Conferido em
 * 04/12/2026 com um video real. Live Photos do iPhone trazem outro bloco (146008172, o trecho
 * em movimento) e contam como foto, que e o que sao.
 */
function album_e_video(array $e): bool
{
    foreach ($e as $k => $v) {
        if ($k === 76647426 || $k === '76647426') {
            return true;
        }
        if (is_array($v) && album_e_video($v)) {
            return true;
        }
    }
    return false;
}

/**
 * Le o album se ja passou ALBUM_INTERVALO desde a ultima leitura (ou se $ja).
 * So um processo le por vez. Devolve a mensagem de erro ou null.
 */
function album_sincronizar(PDO $db, bool $ja = false): ?string
{
    $t = time();
    if (!$ja && $t - (int) get_config($db, 'album_lido_em', '0') < ALBUM_INTERVALO) {
        return null;
    }
    $minha = transacao($db, function () use ($db, $t, $ja) {
        if (!$ja && $t - (int) get_config($db, 'album_lido_em', '0') < ALBUM_INTERVALO) {
            return false;
        }
        set_config($db, 'album_lido_em', (string) $t);
        return true;
    });
    if (!$minha) {
        return null;
    }
    @set_time_limit(60);
    try {
        $a = album_extrair(album_html($db));
        transacao($db, fn () => album_gravar($db, $a, $t));
        vincular($db);
        set_config($db, 'album_ok_em', (string) $t);
        set_config($db, 'album_erro', '');
        return null;
    } catch (Throwable $e) {
        set_config($db, 'album_erro', $e->getMessage());
        set_config($db, 'album_erro_em', (string) $t);
        error_log('[encontro2026] album: ' . $e->getMessage());
        return $e->getMessage();
    }
}

function album_gravar(PDO $db, array $a, int $t): void
{
    $ins = $db->prepare('INSERT OR IGNORE INTO album_pessoas (id, nome, curto, avatar) VALUES (?, ?, ?, ?)');
    $upd = $db->prepare('UPDATE album_pessoas SET nome = ?, curto = ?, avatar = ? WHERE id = ?');
    foreach ($a['pessoas'] as $p) {
        $ins->execute([$p['id'], $p['nome'], $p['curto'], $p['avatar']]);
        $upd->execute([$p['nome'], $p['curto'], $p['avatar'], $p['id']]);
    }
    // lido_em guarda o numero da leitura (nao a hora): duas leituras no mesmo segundo nao se confundem
    $leitura = (int) get_config($db, 'album_leituras', '0') + 1;
    set_config($db, 'album_leituras', (string) $leitura);
    $ins = $db->prepare('INSERT OR IGNORE INTO album_itens (id, contribuidor, url, largura, altura, video, tirada_em, adicionado_em, visto_em, lido_em)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $upd = $db->prepare('UPDATE album_itens SET contribuidor = COALESCE(?, contribuidor), url = ?, largura = ?, altura = ?,
        video = ?, tirada_em = ?, adicionado_em = ?, lido_em = ? WHERE id = ?');
    foreach ($a['itens'] as $i) {
        $ins->execute([$i['id'], $i['contribuidor'], $i['url'], $i['largura'], $i['altura'], $i['video'], $i['tirada_em'], $i['adicionado_em'], $t, $leitura]);
        $upd->execute([$i['contribuidor'], $i['url'], $i['largura'], $i['altura'], $i['video'], $i['tirada_em'], $i['adicionado_em'], $leitura, $i['id']]);
    }
    // so da para saber o que foi apagado quando a pagina trouxe o album inteiro
    if ($a['completo']) {
        $db->prepare('DELETE FROM album_itens WHERE lido_em < ?')->execute([$leitura]);
    }
}

// ---------------------------------------------------------------- vinculo perfil do Google -> cadastro

/** Palavras de um nome: minusculas, sem acento, sem "de/da/dos", sem letra solta. */
function palavras(string $s): array
{
    $s = strtr(mb_strtolower($s, 'UTF-8'), ACENTOS);
    $p = preg_split('/[^a-z]+/', $s, -1, PREG_SPLIT_NO_EMPTY);
    return array_values(array_unique(array_filter($p, fn ($x) => strlen($x) > 1 && !in_array($x, SEM_PESO, true))));
}

/** Semelhanca entre duas palavras, de 0 a 1. */
function parecido(string $a, string $b): float
{
    if ($a === $b) {
        return 1.0;
    }
    $menor = min(strlen($a), strlen($b));
    if ($menor >= 3 && strncmp($a, $b, $menor) === 0) {
        return 0.85; // leo / leonardo
    }
    $prefixo = strspn($a ^ $b, "\0");
    $apelido = $menor >= 3 && $prefixo >= 3 && $prefixo >= 0.6 * $menor ? 0.7 : 0.0; // gabi / gabriela
    $digitacao = 1 - levenshtein($a, $b) / max(strlen($a), strlen($b)); // luiz / luis
    return max($apelido, $digitacao >= 0.75 ? $digitacao : 0.0);
}

/** Quanto o nome do cadastro bate com o nome do Google. */
function nota_nome(array $cadastro, array $google): float
{
    if (!$cadastro || !$google) {
        return 0.0;
    }
    $soma = 0.0;
    $usadas = [];
    foreach ($cadastro as $c) {
        $melhor = 0.0;
        $qual = null;
        foreach ($google as $i => $g) {
            $s = isset($usadas[$i]) ? 0.0 : parecido($c, $g);
            if ($s > $melhor) {
                [$melhor, $qual] = [$s, $i];
            }
        }
        if ($qual !== null) {
            $usadas[$qual] = true;
        }
        $soma += $melhor;
    }
    // o que a pessoa digitou pesa mais que o que sobrou do nome do Google ("Gabi" x "Gabriela Souza")
    return 0.75 * $soma / count($cadastro) + 0.25 * count($usadas) / count($google);
}

/**
 * Quanto do e-mail (antes do @) e formado pelo nome do Google: leroi.oliveira, loliveira, leroioliveira.
 * Devolve [nota, conflito]. Conflito: o e-mail comeca pelo mesmo nome mas segue com outro
 * sobrenome (ana.souza x "Ana Beatriz").
 */
function nota_email(string $email, array $google): array
{
    $local = (string) preg_replace('/[^a-z]/', '', strtr(mb_strtolower((string) strstr($email . '@', '@', true), 'UTF-8'), ACENTOS));
    $n = strlen($local);
    if ($n < 3 || !$google) {
        return [0.0, false];
    }
    $cobertos = 0.0;
    $usadas = [];
    $maiores = $google;
    usort($maiores, fn ($a, $b) => strlen($b) <=> strlen($a));
    foreach ($maiores as $g) {
        if (strlen($g) >= 3 && ($pos = strpos($local, $g)) !== false) {
            $local = substr_replace($local, str_repeat('#', strlen($g)), $pos, strlen($g));
            $cobertos += strlen($g);
            $usadas[$g] = true;
        }
    }
    $livres = array_values(array_filter($google, fn ($g) => !isset($usadas[$g])));
    $iniciais = array_map(fn ($g) => $g[0], $livres);
    $sobra = false;
    foreach (preg_split('/#+/', $local, -1, PREG_SPLIT_NO_EMPTY) as $pedaco) {
        $melhor = 0.0;
        foreach ($livres as $g) {
            $melhor = max($melhor, parecido($pedaco, $g));
        }
        if ($melhor > 0) {
            $cobertos += $melhor * strlen($pedaco);
        } elseif (strlen($pedaco) <= 3) { // iniciais: o "l" de loliveira
            foreach (str_split($pedaco) as $letra) {
                $cobertos += in_array($letra, $iniciais, true) ? 1 : 0;
            }
        } else {
            $sobra = true;
        }
    }
    $nota = $cobertos / $n;
    return [$nota, count($google) >= 2 && $nota > 0 && $nota < 0.5 && $sobra];
}

/** Nota final de um par: a melhor evidencia, com um bonus quando a outra concorda. */
function nota_vinculo(array $google, string $nome, string $email): float
{
    $n = nota_nome(palavras($nome), $google);
    [$e, $conflito] = nota_email($email, $google);
    $nota = max($n, $e) + 0.15 * min($n, $e);
    return $conflito ? $nota * 0.7 : $nota;
}

/** Refaz os vinculos automaticos. Os manuais (painel) ficam como estao. */
function vincular(PDO $db): void
{
    $manuais = [];
    $ocupados = [];
    foreach ($db->query('SELECT contribuidor, participante_id FROM vinculos WHERE manual = 1') as $v) {
        $manuais[$v['contribuidor']] = true;
        if ($v['participante_id'] !== null) {
            $ocupados[$v['participante_id']] = true;
        }
    }
    $cadastros = $db->query('SELECT id, nome, email FROM participantes')->fetchAll();
    $pares = [];
    foreach ($db->query('SELECT id, nome, curto FROM album_pessoas')->fetchAll() as $g) {
        if (isset($manuais[$g['id']])) {
            continue;
        }
        $google = palavras($g['nome'] . ' ' . $g['curto']);
        $notas = [];
        foreach ($cadastros as $c) {
            if (!isset($ocupados[$c['id']])) {
                $notas[$c['id']] = nota_vinculo($google, $c['nome'], $c['email']);
            }
        }
        arsort($notas);
        $top = array_slice($notas, 0, 2, true);
        $v = array_values($top);
        if ($v && $v[0] >= VINCULO_MINIMO && (!isset($v[1]) || $v[0] - $v[1] >= VINCULO_FOLGA)) {
            $pares[] = [$v[0], $g['id'], (string) array_key_first($top)];
        }
    }
    // cada cadastro fica com o perfil do Google que mais se parece com ele
    usort($pares, fn ($a, $b) => $b[0] <=> $a[0]);
    $novos = [];
    $usados = [];
    foreach ($pares as [$nota, $gid, $pid]) {
        if (!isset($usados[$pid])) {
            $usados[$pid] = true;
            $novos[] = [$gid, $pid, round(min($nota, 1.0), 3)];
        }
    }
    transacao($db, function () use ($db, $novos) {
        $db->exec('DELETE FROM vinculos WHERE manual = 0');
        $ins = $db->prepare('INSERT INTO vinculos (contribuidor, participante_id, nota, manual) VALUES (?, ?, ?, 0)');
        foreach ($novos as $v) {
            $ins->execute($v);
        }
    });
}

/** Vinculo feito no painel. $pid: id do cadastro, '' para "ninguem" ou null para voltar ao automatico. */
function vincular_manual(PDO $db, string $gid, ?string $pid): void
{
    transacao($db, function () use ($db, $gid, $pid) {
        $db->prepare('DELETE FROM vinculos WHERE contribuidor = ?')->execute([$gid]);
        if ($pid !== null) {
            $db->prepare('INSERT INTO vinculos (contribuidor, participante_id, nota, manual) VALUES (?, ?, 1, 1)')
                ->execute([$gid, $pid === '' ? null : $pid]);
        }
    });
    vincular($db);
}

// ---------------------------------------------------------------- contagens e feed

/** Fotos e videos por cadastro: [participante_id => ['fotos' => n, 'videos' => n]]. */
function midias_por_participante(PDO $db, ?string $pid = null): array
{
    $st = $db->prepare('SELECT v.participante_id AS id, SUM(i.video = 0) AS fotos, SUM(i.video = 1) AS videos
        FROM album_itens i JOIN vinculos v ON v.contribuidor = i.contribuidor
        WHERE v.participante_id IS NOT NULL' . ($pid ? ' AND v.participante_id = ?' : '') . '
        GROUP BY v.participante_id');
    $st->execute($pid ? [$pid] : []);
    $r = [];
    foreach ($st as $l) {
        $r[$l['id']] = ['fotos' => (int) $l['fotos'], 'videos' => (int) $l['videos']];
    }
    return $r;
}

function album_totais(PDO $db): array
{
    $t = $db->query('SELECT COUNT(*) AS total, COALESCE(SUM(i.video), 0) AS videos,
            COALESCE(SUM(v.participante_id IS NULL), 0) AS sem_vinculo
        FROM album_itens i LEFT JOIN vinculos v ON v.contribuidor = i.contribuidor')->fetch();
    return [
        'fotos' => (int) $t['total'] - (int) $t['videos'],
        'videos' => (int) $t['videos'],
        'sem_vinculo' => (int) $t['sem_vinculo'],
        'lido_em' => (int) get_config($db, 'album_ok_em', '0') ?: null,
    ];
}

/** Link de um item no Google Fotos, a partir do link do album. */
function album_item_link(string $album, string $id): string
{
    return $album === '' ? ALBUM_URL : (string) preg_replace('#(/share/[A-Za-z0-9_-]+)\?#', '$1/photo/' . rawurlencode($id) . '?', $album, 1);
}

/** Feed: o que entrou por ultimo no album primeiro, com quem postou. $cidade filtra pela sede do cadastro. */
function feed(PDO $db, ?string $cidade, int $de, int $n): array
{
    $st = $db->prepare('SELECT i.id, i.url, i.largura, i.altura, i.video, i.tirada_em, p.nome, p.cidade, g.curto, g.nome AS google
        FROM album_itens i
        LEFT JOIN vinculos v ON v.contribuidor = i.contribuidor
        LEFT JOIN participantes p ON p.id = v.participante_id
        LEFT JOIN album_pessoas g ON g.id = i.contribuidor
        ' . ($cidade ? 'WHERE p.cidade = ?' : '') . '
        ORDER BY i.adicionado_em DESC, i.visto_em DESC, i.id
        LIMIT ? OFFSET ?');
    $st->execute(array_merge($cidade ? [$cidade] : [], [$n + 1, $de]));
    $linhas = $st->fetchAll();
    $album = get_config($db, 'album_link', '');
    $itens = array_map(fn ($l) => [
        'id' => $l['id'],
        'url' => $l['url'],
        'w' => (int) $l['largura'],
        'h' => (int) $l['altura'],
        'video' => (bool) $l['video'],
        'tirada_em' => (int) $l['tirada_em'],
        // sem cadastro ligado, mostra so o primeiro nome do Google
        'autor' => $l['nome'] ?? ($l['curto'] ?: (explode(' ', (string) $l['google'])[0] ?: null)),
        'cidade' => $l['cidade'],
        'link' => album_item_link($album, $l['id']),
    ], array_slice($linhas, 0, $n));
    return ['itens' => $itens, 'mais' => count($linhas) > $n];
}
