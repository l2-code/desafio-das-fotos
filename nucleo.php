<?php
// Nucleo do Desafio das Fotos: regras, banco SQLite e funcoes do jogo.
// Usado por api.php e admin.php. Nao tem saida propria.
declare(strict_types=1);

const CIDADES = ['pelotas' => 'Pelotas', 'poa' => 'Porto Alegre', 'sp' => 'São Paulo'];
const SORTEIO_INICIAL = 7;  // desafios no cadastro, contando os obrigatorios
const LIBERA_MAIS = 3;      // liberados quando todos os atuais estiverem feitos
const ALBUM_URL = 'https://photos.app.goo.gl/Uz1s3aPCuBYN3SEs8';

require_once __DIR__ . '/album.php';

// ---------------------------------------------------------------- dados

/** Pasta dos dados, fora do public_html (/home/<conta>/encontro2026_dados). */
function pasta_dados(): string
{
    static $p = null;
    if ($p === null) {
        $p = getenv('ENCONTRO_DADOS') ?: dirname(__DIR__, 2) . '/encontro2026_dados';
        if (!is_dir($p) && !mkdir($p, 0700, true) && !is_dir($p)) {
            throw new RuntimeException('Nao deu para criar a pasta de dados: ' . $p);
        }
    }
    return $p;
}

/** config.php da pasta de dados. Hoje so tem 'admin_senha'. */
function config(): array
{
    static $c = null;
    if ($c === null) {
        $f = pasta_dados() . '/config.php';
        $c = is_file($f) ? (array) require $f : [];
    }
    return $c;
}

function db(): PDO
{
    static $db = null;
    if ($db) {
        return $db;
    }
    $db = new PDO('sqlite:' . pasta_dados() . '/encontro.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA busy_timeout = 8000');
    $db->exec('PRAGMA foreign_keys = ON');
    // Journal padrao (sem WAL): funciona em qualquer disco da hospedagem, e as
    // escritas sao pequenas. A criacao fica travada para varios acessos simultaneos.
    $versao = (int) $db->query('PRAGMA user_version')->fetchColumn();
    if ($versao < 1) {
        // SQL compativel com SQLite antigo (sem UPSERT, sem RETURNING).
        transacao($db, fn () => $db->exec("
            CREATE TABLE IF NOT EXISTS participantes (
                id        TEXT PRIMARY KEY,
                email     TEXT NOT NULL UNIQUE,
                token     TEXT NOT NULL UNIQUE,
                nome      TEXT NOT NULL,
                cidade    TEXT NOT NULL,
                criado_em TEXT NOT NULL DEFAULT (datetime('now'))
            );
            CREATE TABLE IF NOT EXISTS desafios (
                id        INTEGER PRIMARY KEY,
                emoji     TEXT NOT NULL,
                titulo    TEXT NOT NULL,
                descricao TEXT NOT NULL,
                pontos    INTEGER NOT NULL,
                ativo     INTEGER NOT NULL DEFAULT 1
            );
            CREATE TABLE IF NOT EXISTS sorteados (
                participante_id TEXT NOT NULL REFERENCES participantes(id) ON DELETE CASCADE,
                desafio_id      INTEGER NOT NULL REFERENCES desafios(id),
                ordem           INTEGER NOT NULL,
                lote            INTEGER NOT NULL,
                feito_em        TEXT,
                PRIMARY KEY (participante_id, desafio_id)
            );
            CREATE TABLE IF NOT EXISTS config (chave TEXT PRIMARY KEY, valor TEXT NOT NULL);
            PRAGMA user_version = 1;
        "));
    }
    if ($versao < 2) {
        // album do Google Fotos: quem postou, o que postou e a qual cadastro cada perfil foi ligado
        transacao($db, fn () => $db->exec("
            CREATE TABLE IF NOT EXISTS album_pessoas (
                id     TEXT PRIMARY KEY,
                nome   TEXT NOT NULL,
                curto  TEXT NOT NULL DEFAULT '',
                avatar TEXT NOT NULL DEFAULT ''
            );
            CREATE TABLE IF NOT EXISTS album_itens (
                id           TEXT PRIMARY KEY,
                contribuidor TEXT,
                url          TEXT NOT NULL,
                largura      INTEGER NOT NULL DEFAULT 0,
                altura       INTEGER NOT NULL DEFAULT 0,
                video        INTEGER NOT NULL DEFAULT 0,
                tirada_em    INTEGER NOT NULL DEFAULT 0,
                adicionado_em INTEGER NOT NULL DEFAULT 0,
                visto_em     INTEGER NOT NULL,
                lido_em      INTEGER NOT NULL
            );
            CREATE INDEX IF NOT EXISTS album_itens_ordem ON album_itens (adicionado_em DESC, visto_em DESC);
            CREATE TABLE IF NOT EXISTS vinculos (
                contribuidor    TEXT PRIMARY KEY,
                participante_id TEXT REFERENCES participantes(id) ON DELETE CASCADE,
                nota            REAL NOT NULL DEFAULT 0,
                manual          INTEGER NOT NULL DEFAULT 0
            );
            PRAGMA user_version = 2;
        "));
    }
    if ($versao < 3) {
        // desafio obrigatorio: aparece para todos, no topo, fora do sorteio.
        // Confere de novo dentro da trava: outro acesso pode ter migrado antes.
        transacao($db, function () use ($db) {
            if ((int) $db->query('PRAGMA user_version')->fetchColumn() >= 3) {
                return;
            }
            $db->exec("ALTER TABLE desafios ADD COLUMN obrigatorio INTEGER NOT NULL DEFAULT 0");
            $db->exec("DELETE FROM config WHERE chave = 'desafios_versao'");
            $db->exec('PRAGMA user_version = 3');
        });
    }
    sincronizar_desafios($db);
    return $db;
}

/** Roda $fn com a escrita travada (BEGIN IMMEDIATE evita impasse entre processos). */
function transacao(PDO $db, callable $fn)
{
    $db->exec('BEGIN IMMEDIATE');
    try {
        $r = $fn();
        $db->exec('COMMIT');
        return $r;
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

function get_config(PDO $db, string $chave, string $padrao): string
{
    $st = $db->prepare('SELECT valor FROM config WHERE chave = ?');
    $st->execute([$chave]);
    $v = $st->fetchColumn();
    return $v === false ? $padrao : (string) $v;
}

function set_config(PDO $db, string $chave, string $valor): void
{
    $db->prepare('INSERT OR IGNORE INTO config (chave, valor) VALUES (?, ?)')->execute([$chave, $valor]);
    $db->prepare('UPDATE config SET valor = ? WHERE chave = ?')->execute([$valor, $chave]);
}

function aberto(PDO $db): bool
{
    return get_config($db, 'aberto', '1') === '1';
}

/** Copia desafios.php para o banco quando o arquivo muda. */
function sincronizar_desafios(PDO $db): void
{
    $arq = __DIR__ . '/desafios.php';
    $versao = filemtime($arq) . ':' . filesize($arq);
    if (get_config($db, 'desafios_versao', '') === $versao) {
        return;
    }
    $lista = require $arq;
    transacao($db, function () use ($db, $lista, $versao) {
        $db->exec('UPDATE desafios SET ativo = 0');
        $ins = $db->prepare('INSERT OR IGNORE INTO desafios (id, emoji, titulo, descricao, pontos, obrigatorio, ativo) VALUES (?, ?, ?, ?, ?, ?, 1)');
        $upd = $db->prepare('UPDATE desafios SET emoji = ?, titulo = ?, descricao = ?, pontos = ?, obrigatorio = ?, ativo = 1 WHERE id = ?');
        foreach ($lista as $d) {
            $obrig = empty($d['obrigatorio']) ? 0 : 1;
            $ins->execute([(int) $d['id'], $d['emoji'], $d['titulo'], $d['descricao'], (int) $d['pontos'], $obrig]);
            $upd->execute([$d['emoji'], $d['titulo'], $d['descricao'], (int) $d['pontos'], $obrig, (int) $d['id']]);
        }
        set_config($db, 'desafios_versao', $versao);
    });
}

// ---------------------------------------------------------------- respostas

function responder(array $dados, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    depois_de_responder();
    exit;
}

/** Guarda $fn para rodar depois que a resposta sair; sem $fn, roda o que foi guardado. */
function depois_de_responder(?callable $fn = null): void
{
    static $fila = [];
    if ($fn) {
        $fila[] = $fn;
        return;
    }
    if (!$fila) {
        return;
    }
    // fecha a conexao para quem pediu nao esperar a leitura do album
    ignore_user_abort(true);
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    foreach ($fila as $f) {
        try {
            $f();
        } catch (Throwable $e) {
            error_log('[encontro2026] depois: ' . $e->getMessage());
        }
    }
    $fila = [];
}

function erro(string $msg, int $status = 400): never
{
    responder(['error' => $msg, 'code' => $status], $status);
}

function entrada(): array
{
    $d = json_decode((string) file_get_contents('php://input'), true);
    return is_array($d) ? $d : [];
}

// ---------------------------------------------------------------- validacao

function email_valido($v): string
{
    $e = strtolower(trim((string) $v));
    if (strlen($e) > 190 || !filter_var($e, FILTER_VALIDATE_EMAIL)) {
        erro('Digite um e-mail válido.');
    }
    return $e;
}

function nome_valido($v): string
{
    $n = trim((string) preg_replace('/\s+/u', ' ', (string) $v));
    $letras = (int) preg_match_all('/./us', $n);
    if ($letras < 2) {
        erro('Digite seu nome.');
    }
    if ($letras > 40) {
        erro('Use até 40 letras no nome.');
    }
    return $n;
}

function cidade_valida($v): string
{
    if (!is_string($v) || !isset(CIDADES[$v])) {
        erro('Escolha de onde você está participando.');
    }
    return $v;
}

// ---------------------------------------------------------------- jogo

function buscar_por_email(PDO $db, string $email): ?array
{
    $st = $db->prepare('SELECT * FROM participantes WHERE email = ?');
    $st->execute([$email]);
    return $st->fetch() ?: null;
}

function participante_por_token(PDO $db, $token): array
{
    $st = $db->prepare('SELECT * FROM participantes WHERE token = ?');
    $st->execute([is_string($token) ? $token : '']);
    return $st->fetch() ?: erro('Sua sessão acabou. Entre de novo com seu e-mail.', 401);
}

/** Da a pessoa os desafios obrigatorios ativos que ela ainda nao tem (ordem 0: topo da lista). */
function dar_obrigatorios(PDO $db, string $pid): array
{
    $st = $db->prepare('SELECT id, emoji, titulo, descricao, pontos, obrigatorio FROM desafios
        WHERE ativo = 1 AND obrigatorio = 1 AND id NOT IN (SELECT desafio_id FROM sorteados WHERE participante_id = ?)
        ORDER BY id');
    $st->execute([$pid]);
    $novos = $st->fetchAll();
    $ins = $db->prepare('INSERT INTO sorteados (participante_id, desafio_id, ordem, lote) VALUES (?, ?, 0, 0)');
    foreach ($novos as $d) {
        $ins->execute([$pid, (int) $d['id']]);
    }
    return array_map('formatar_desafio', $novos);
}

/**
 * Sorteia ate $n desafios (fora os obrigatorios) que a pessoa ainda nao tem, em rodizio pela
 * sede dela: sai primeiro o que menos saiu na sede, entao um desafio so se repete na sede depois
 * que todos ja sairam la. Entre os empatados, a escolha e aleatoria. Roda dentro de transacao(),
 * entao dois cadastros ao mesmo tempo nao leem a mesma contagem. Devolve os novos.
 */
function sortear(PDO $db, string $pid, int $n, int $lote): array
{
    if ($n <= 0) {
        return [];
    }
    $st = $db->prepare('SELECT d.id, d.emoji, d.titulo, d.descricao, d.pontos, d.obrigatorio,
            (SELECT COUNT(*) FROM sorteados s JOIN participantes p ON p.id = s.participante_id
              WHERE s.desafio_id = d.id AND p.cidade = (SELECT cidade FROM participantes WHERE id = ?)) AS na_sede
        FROM desafios d
        WHERE d.ativo = 1 AND d.obrigatorio = 0
          AND d.id NOT IN (SELECT desafio_id FROM sorteados WHERE participante_id = ?)');
    $st->execute([$pid, $pid]);
    $livres = $st->fetchAll();
    shuffle($livres);
    // usort e estavel no PHP 8: entre os empatados fica a ordem embaralhada acima
    usort($livres, fn ($a, $b) => (int) $a['na_sede'] <=> (int) $b['na_sede']);
    $novos = array_slice($livres, 0, $n);

    $st = $db->prepare('SELECT COALESCE(MAX(ordem), 0) FROM sorteados WHERE participante_id = ?');
    $st->execute([$pid]);
    $ordem = (int) $st->fetchColumn();
    $ins = $db->prepare('INSERT INTO sorteados (participante_id, desafio_id, ordem, lote) VALUES (?, ?, ?, ?)');
    foreach ($novos as $i => $d) {
        $ins->execute([$pid, (int) $d['id'], $ordem + $i + 1, $lote]);
    }
    return array_map('formatar_desafio', $novos);
}

/** Quando todos os desafios atuais estao feitos, libera mais (ate acabar o conjunto). */
function liberar_se_preciso(PDO $db, string $pid): array
{
    // quem se cadastrou antes de um obrigatorio existir ganha ele agora, no topo
    $obrig = dar_obrigatorios($db, $pid);
    $st = $db->prepare('SELECT COUNT(*) AS total, COUNT(feito_em) AS feitos, COALESCE(MAX(lote), 0) AS lote
        FROM sorteados WHERE participante_id = ?');
    $st->execute([$pid]);
    $r = $st->fetch();
    if ((int) $r['feitos'] < (int) $r['total']) {
        return $obrig;
    }
    $n = (int) $r['total'] === 0 ? SORTEIO_INICIAL : LIBERA_MAIS;
    return array_merge($obrig, sortear($db, $pid, $n, (int) $r['lote'] + 1));
}

function formatar_desafio(array $d): array
{
    return [
        'id' => (int) $d['id'],
        'emoji' => $d['emoji'],
        'titulo' => $d['titulo'],
        'descricao' => $d['descricao'],
        'pontos' => (int) $d['pontos'],
        'obrigatorio' => !empty($d['obrigatorio']),
    ];
}

/** Tudo o que a tela de desafios precisa de uma pessoa. */
function estado(PDO $db, array $p): array
{
    $st = $db->prepare('SELECT d.id, d.emoji, d.titulo, d.descricao, d.pontos, d.obrigatorio, s.feito_em IS NOT NULL AS feito
        FROM sorteados s JOIN desafios d ON d.id = s.desafio_id
        WHERE s.participante_id = ? ORDER BY d.obrigatorio DESC, s.ordem');
    $st->execute([$p['id']]);
    $lista = [];
    $pontos = 0;
    foreach ($st->fetchAll() as $d) {
        $item = formatar_desafio($d) + ['feito' => (bool) $d['feito']];
        $pontos += $item['feito'] ? $item['pontos'] : 0;
        $lista[] = $item;
    }
    $st = $db->prepare('SELECT COUNT(*) FROM desafios
        WHERE ativo = 1 AND obrigatorio = 0 AND id NOT IN (SELECT desafio_id FROM sorteados WHERE participante_id = ?)');
    $st->execute([$p['id']]);
    return [
        'participante' => ['id' => $p['id'], 'nome' => $p['nome'], 'cidade' => $p['cidade']],
        'pontos' => $pontos,
        'desafios' => $lista,
        'libera' => min(LIBERA_MAIS, (int) $st->fetchColumn()),
        'aberto' => aberto($db),
        'album' => ALBUM_URL,
        'midias' => midias_por_participante($db, $p['id'])[$p['id']] ?? ['fotos' => 0, 'videos' => 0],
    ];
}

/** Pontos de todo mundo. $com_email so no painel. */
function placar(PDO $db, bool $com_email = false): array
{
    $rows = $db->query("SELECT p.id, p.nome, p.email, p.cidade, p.criado_em,
            COALESCE(SUM(CASE WHEN s.feito_em IS NOT NULL THEN d.pontos ELSE 0 END), 0) AS pontos,
            COUNT(s.feito_em) AS feitos,
            COALESCE(MAX(s.feito_em), '') AS ultimo
        FROM participantes p
        LEFT JOIN sorteados s ON s.participante_id = p.id
        LEFT JOIN desafios d ON d.id = s.desafio_id
        GROUP BY p.id")->fetchAll();
    // empate: quem chegou primeiro na pontuacao fica na frente
    usort($rows, fn ($a, $b) => ((int) $b['pontos'] <=> (int) $a['pontos']) ?: strcmp($a['ultimo'], $b['ultimo']));
    $midias = midias_por_participante($db);
    return array_map(fn ($r) => [
        'id' => $r['id'],
        'nome' => $r['nome'],
        'cidade' => $r['cidade'],
        'pontos' => (int) $r['pontos'],
        'feitos' => (int) $r['feitos'],
        'fotos' => $midias[$r['id']]['fotos'] ?? 0,
        'videos' => $midias[$r['id']]['videos'] ?? 0,
    ] + ($com_email ? ['email' => $r['email'], 'criado_em' => $r['criado_em']] : []), $rows);
}

function ranking(PDO $db): array
{
    $todos = placar($db);
    // Disputa das sedes com peso pelo tamanho: pontos da sede / (cadastrados da sede x pontos
    // possiveis por pessoa). Cada cadastro novo entra na conta da sede na hora, pontuando ou nao.
    $teto = (int) $db->query('SELECT COALESCE(SUM(pontos), 0) FROM desafios WHERE ativo = 1')->fetchColumn();
    $cidades = [];
    foreach (CIDADES as $k => $_) {
        $cidades[$k] = ['cidade' => $k, 'pct' => 0.0, 'pontos' => 0, 'pessoas' => 0, 'jogadores' => 0, 'fotos' => 0, 'videos' => 0];
    }
    $top = [];
    foreach ($todos as $p) {
        if ($p['pontos'] > 0) {
            $top[] = $p;
        }
        if (!isset($cidades[$p['cidade']])) {
            continue;
        }
        $c = &$cidades[$p['cidade']];
        $c['pessoas']++;
        $c['fotos'] += $p['fotos'];
        $c['videos'] += $p['videos'];
        if ($p['pontos'] > 0) {
            $c['pontos'] += $p['pontos'];
            $c['jogadores']++;
        }
        unset($c);
    }
    foreach ($cidades as &$c) {
        $c['pct'] = $c['pessoas'] && $teto ? round(100 * $c['pontos'] / ($c['pessoas'] * $teto), 1) : 0.0;
    }
    unset($c);
    $cidades = array_values($cidades);
    // ordena pela media exata (produto cruzado, sem arredondar); empate fica com mais pontos
    usort($cidades, fn ($a, $b) => ($b['pontos'] * $a['pessoas'] <=> $a['pontos'] * $b['pessoas']) ?: $b['pontos'] <=> $a['pontos']);
    return ['top' => $top, 'cidades' => $cidades, 'teto' => $teto, 'participantes' => count($todos), 'aberto' => aberto($db), 'album' => album_totais($db)];
}
