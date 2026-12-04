<?php
// Painel da organizacao: abrir/encerrar, ver participantes com e-mail, baixar CSV, zerar.
// Senha em admin_senha no config.php da pasta de dados (fora do public_html).
declare(strict_types=1);
require __DIR__ . '/nucleo.php';

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

$senha = (string) (config()['admin_senha'] ?? '');
if ($senha === '') {
    http_response_code(503);
    exit('Painel desligado: falta admin_senha no config.php da pasta de dados.');
}

$pasta_sessao = pasta_dados() . '/sessoes';
if (!is_dir($pasta_sessao)) {
    mkdir($pasta_sessao, 0700, true);
}
session_save_path($pasta_sessao);
session_name('encontro2026_admin');
session_set_cookie_params([
    'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

$db = db();
$logado = !empty($_SESSION['ok']);
$self = strtok($_SERVER['REQUEST_URI'] ?? 'admin.php', '?');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (isset($_POST['senha'])) {
        if (hash_equals($senha, (string) $_POST['senha'])) {
            session_regenerate_id(true);
            $_SESSION = ['ok' => true, 'csrf' => bin2hex(random_bytes(16))];
        } else {
            sleep(1);
            $_SESSION['msg'] = 'Senha errada.';
        }
    } elseif ($logado && hash_equals((string) ($_SESSION['csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
        switch ($_POST['acao'] ?? '') {
            case 'abrir':
                set_config($db, 'aberto', '1');
                $_SESSION['msg'] = 'Desafios abertos.';
                break;
            case 'fechar':
                set_config($db, 'aberto', '0');
                $_SESSION['msg'] = 'Desafios encerrados: ninguém marca mais nada, e o ranking vira "Ranking final".';
                break;
            case 'zerar':
                if (($_POST['confirma'] ?? '') === 'ZERAR') {
                    transacao($db, function () use ($db) {
                        $db->exec('DELETE FROM sorteados');
                        $db->exec('DELETE FROM participantes');
                    });
                    $_SESSION['msg'] = 'Tudo zerado. Quem estava com o app aberto volta para a tela de e-mail.';
                } else {
                    $_SESSION['msg'] = 'Nada foi apagado: digite ZERAR para confirmar.';
                }
                break;
            case 'sair':
                $_SESSION = [];
                session_destroy();
                break;
        }
    }
    header('Location: ' . $self, true, 303);
    exit;
}

if ($logado && isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ranking-encontro-l2-' . date('Y-m-d-Hi') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM: o Excel abre com acentos certos
    fputcsv($out, ['posicao', 'nome', 'email', 'cidade', 'pontos', 'desafios_feitos', 'cadastro_utc'], ';');
    foreach (placar($db, true) as $i => $p) {
        fputcsv($out, [$i + 1, $p['nome'], $p['email'], CIDADES[$p['cidade']] ?? $p['cidade'], $p['pontos'], $p['feitos'], $p['criado_em']], ';');
    }
    exit;
}

$msg = $_SESSION['msg'] ?? '';
unset($_SESSION['msg']);
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Painel · Desafio das fotos</title>
<style>
  body { margin: 0; background: #171b21; color: #f2f3f4; font: 15px/1.45 system-ui, -apple-system, sans-serif; }
  main { max-width: 860px; margin: 0 auto; padding: 24px 16px 60px; }
  h1 { font-size: 24px; margin: 0 0 4px; } h2 { font-size: 17px; margin: 28px 0 10px; }
  .muted { color: #8a909b; } .msg { background: #242a33; border-left: 3px solid #27e5bf; padding: 10px 14px; border-radius: 8px; margin: 14px 0; }
  .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
  .card { background: #242a33; border-radius: 12px; padding: 12px 14px; } .card b { display: block; font-size: 24px; }
  form.inline { display: inline-block; margin: 0 8px 8px 0; }
  button, .btn { background: #27e5bf; color: #0d1013; border: 0; border-radius: 999px; padding: 10px 18px; font: inherit; font-weight: 700; cursor: pointer; text-decoration: none; display: inline-block; }
  .ghost { background: transparent; color: #f2f3f4; border: 1.5px solid #323a46; } .danger { background: #ff7a7a; }
  input { background: #242a33; color: #f2f3f4; border: 1.5px solid #323a46; border-radius: 10px; padding: 10px 12px; font: inherit; }
  table { width: 100%; border-collapse: collapse; font-size: 14px; } th, td { text-align: left; padding: 8px 6px; border-bottom: 1px solid #323a46; }
  th { color: #8a909b; font-weight: 600; } td.n { text-align: right; font-variant-numeric: tabular-nums; }
  .tabela { overflow-x: auto; }
</style>
</head>
<body>
<main>
<?php if (!$logado): ?>
  <h1>Painel do Desafio das fotos</h1>
  <p class="muted">Área da organização.</p>
  <?php if ($msg): ?><div class="msg"><?= h($msg) ?></div><?php endif; ?>
  <form method="post">
    <input type="password" name="senha" placeholder="Senha" autocomplete="current-password" autofocus required>
    <button type="submit">Entrar</button>
  </form>
<?php else:
    $todos = placar($db, true);
    $rk = ranking($db);
    $checks = (int) $db->query('SELECT COUNT(feito_em) FROM sorteados')->fetchColumn();
    $aberto = aberto($db);
    $csrf = h($_SESSION['csrf']);
?>
  <h1>Painel do Desafio das fotos</h1>
  <p class="muted">Desafios <?= $aberto ? '<b style="color:#27e5bf">abertos</b>' : '<b style="color:#ffb547">encerrados</b>' ?> · atualize a página para ver números novos</p>
  <?php if ($msg): ?><div class="msg"><?= h($msg) ?></div><?php endif; ?>

  <div class="cards">
    <div class="card"><b><?= count($todos) ?></b><span class="muted">cadastrados</span></div>
    <div class="card"><b><?= count($rk['top']) ?></b><span class="muted">pontuando</span></div>
    <div class="card"><b><?= $checks ?></b><span class="muted">desafios marcados</span></div>
    <?php foreach ($rk['cidades'] as $c): ?>
      <div class="card"><b><?= (int) $c['pontos'] ?></b><span class="muted"><?= h(CIDADES[$c['cidade']]) ?> · <?= (int) $c['jogadores'] ?> pontuando</span></div>
    <?php endforeach; ?>
  </div>

  <h2>Ações</h2>
  <form class="inline" method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>">
    <?php if ($aberto): ?><button name="acao" value="fechar">Encerrar desafios</button>
    <?php else: ?><button name="acao" value="abrir">Reabrir desafios</button><?php endif; ?>
  </form>
  <a class="btn ghost" href="?csv=1">Baixar CSV (com e-mails)</a>
  <form class="inline" method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><button class="ghost" name="acao" value="sair">Sair</button></form>

  <h2>Participantes</h2>
  <div class="tabela"><table>
    <tr><th>#</th><th>Nome</th><th>E-mail</th><th>Cidade</th><th class="n">Pontos</th><th class="n">Feitos</th></tr>
    <?php foreach ($todos as $i => $p): ?>
      <tr><td><?= $i + 1 ?></td><td><?= h($p['nome']) ?></td><td><?= h($p['email']) ?></td><td><?= h(CIDADES[$p['cidade']] ?? $p['cidade']) ?></td><td class="n"><?= $p['pontos'] ?></td><td class="n"><?= $p['feitos'] ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$todos): ?><tr><td colspan="6" class="muted">Ninguém se cadastrou ainda.</td></tr><?php endif; ?>
  </table></div>

  <h2>Zerar tudo</h2>
  <p class="muted">Apaga participantes e marcações (os desafios continuam). Use antes do evento para tirar os testes.</p>
  <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input name="confirma" placeholder="Digite ZERAR" autocomplete="off">
    <button class="danger" name="acao" value="zerar">Zerar</button>
  </form>
<?php endif; ?>
</main>
</body>
</html>
