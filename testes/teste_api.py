#!/usr/bin/env python3
"""Testa a API e o painel de ponta a ponta. Precisa de banco VAZIO.

    python3 testes/teste_api.py [URL]     # padrao: http://127.0.0.1:8032/fotos-encontro-2026/

A senha do painel vem de ENCONTRO_ADMIN_SENHA ou de dev/config.php.
O teste cria participantes e encerra/reabre o jogo. Em producao, rode so antes do
evento e zere pelo painel logo depois.
"""
import http.cookiejar
import json
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

# o conjunto de desafios sai do proprio desafios.php (total e soma dos pontos)
_LINHAS = [l for l in open(os.path.join(os.path.dirname(__file__), '..', 'desafios.php'), encoding='utf-8') if "'pontos' =>" in l]
_PONTOS = [int(re.search(r"'pontos' => (\d+)", l).group(1)) for l in _LINHAS]
OBRIG = [int(re.search(r"'id' => (\d+)", l).group(1)) for l in _LINHAS if "'obrigatorio' => true" in l]
TOTAL, TETO, SORTEAVEIS = len(_PONTOS), sum(_PONTOS), len(_PONTOS) - len(OBRIG)
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8032/fotos-encontro-2026/').rstrip('/') + '/'
# O mod_security da HostGator recusa (406) requisicoes sem cara de navegador.
CABECALHOS = [('User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/131.0 Safari/537.36'),
              ('Accept', '*/*'), ('Accept-Language', 'pt-BR')]


def abridor(*handlers):
    o = urllib.request.build_opener(*handlers)
    o.addheaders = CABECALHOS
    return o


def senha_admin():
    if os.environ.get('ENCONTRO_ADMIN_SENHA'):
        return os.environ['ENCONTRO_ADMIN_SENHA']
    cfg = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'dev', 'config.php')
    return re.search(r"'admin_senha'\s*=>\s*'([^']+)'", open(cfg, encoding='utf-8').read()).group(1)


web = abridor()
ok, falhas = 0, []


def chk(cond, nome):
    global ok
    if cond:
        ok += 1
    else:
        falhas.append(nome)
        print('FALHOU:', nome)


def api(a, body=None):
    req = urllib.request.Request(B + 'api.php?a=' + a, data=None if body is None else json.dumps(body).encode(),
                                 method='GET' if body is None else 'POST')
    try:
        with web.open(req) as r:
            return r.status, json.load(r)
    except urllib.error.HTTPError as e:
        return e.code, json.load(e)


# entrada em duas etapas
s, r = api('entrar', {'email': ' Ana.Teste@Exemplo.com '}); chk(s == 200 and r == {'novo': True}, 'entrar novo')
s, r = api('entrar', {'email': 'nao-e-email'}); chk(s == 400 and 'e-mail' in r['error'], 'email invalido')
s, r = api('cadastrar', {'email': 'ana.teste@exemplo.com', 'nome': 'A', 'cidade': 'pelotas'}); chk(s == 400, 'nome curto')
s, r = api('cadastrar', {'email': 'ana.teste@exemplo.com', 'nome': 'Ana', 'cidade': 'xx'}); chk(s == 400, 'cidade invalida')
s, r = api('cadastrar', {'email': 'ana.teste@exemplo.com', 'nome': 'Ana', 'cidade': 'online'}); chk(s == 400, 'sem sede Online')
s, r = api('cadastrar', {'email': 'ana.teste@exemplo.com', 'nome': '  Ana   Teste ', 'cidade': 'pelotas'})
chk(s == 200 and r['novos'] == 7 and len(r['desafios']) == 7 and r['pontos'] == 0 and r['libera'] == 3, 'cadastro sorteia 7')
chk(r['participante']['nome'] == 'Ana Teste', 'nome normalizado')
chk(OBRIG and [d['id'] for d in r['desafios'][:len(OBRIG)]] == OBRIG and all(d['obrigatorio'] for d in r['desafios'][:len(OBRIG)])
    and not any(d['obrigatorio'] for d in r['desafios'][len(OBRIG):]), 'obrigatorio no topo, o resto sorteado')
tok = r['token']
ids = [d['id'] for d in r['desafios']]
s, r2 = api('cadastrar', {'email': 'ANA.TESTE@exemplo.com', 'nome': 'Outra', 'cidade': 'sp'})
chk(s == 200 and r2['token'] == tok and r2['novos'] == 0 and r2['participante']['nome'] == 'Ana Teste',
    'cadastro repetido devolve o mesmo perfil')
s, r = api('entrar', {'email': 'ana.teste@exemplo.com'}); chk(s == 200 and r['token'] == tok, 'volta pelo e-mail')
s, r = api('me', {'token': 'x' * 32}); chk(s == 401, 'token invalido 401')

# desafios
s, r = api('check', {'token': tok, 'desafio': 999, 'feito': True}); chk(s == 404, 'desafio fora da lista')
pts = 0
for d in ids[:6]:
    s, r = api('check', {'token': tok, 'desafio': d, 'feito': True})
    pts += next(x['pontos'] for x in r['desafios'] if x['id'] == d)
chk(r['pontos'] == pts and not r['liberados'], '6 marcados, sem liberar')
s, r = api('check', {'token': tok, 'desafio': ids[0], 'feito': True}); chk(r['pontos'] == pts, 'marcar de novo nao soma')
s, r = api('check', {'token': tok, 'desafio': ids[6], 'feito': True})
chk(len(r['liberados']) == 3 and len(r['desafios']) == 10 and r['libera'] == min(3, SORTEAVEIS - 9), '7o check libera +3')
s, r = api('check', {'token': tok, 'desafio': ids[1], 'feito': False})
chk(not r['liberados'] and len(r['desafios']) == 10, 'desmarcar nao tira liberados')

# ranking
s, r = api('cadastrar', {'email': 'bia@exemplo.com', 'nome': '<b>Bia</b>', 'cidade': 'sp'})
api('check', {'token': r['token'], 'desafio': r['desafios'][0]['id'], 'feito': True})
s, rk = api('ranking')
chk(s == 200 and len(rk['top']) == 2 and rk['participantes'] == 2 and rk['top'][0]['nome'] == 'Ana Teste', 'ranking ordem')
chk('email' not in json.dumps(rk) and 'token' not in json.dumps(rk), 'ranking sem email nem token')
chk(sum(c['pontos'] for c in rk['cidades']) == sum(p['pontos'] for p in rk['top'])
    and rk['cidades'][0]['cidade'] == 'pelotas', 'cidades somam')
# sedes: % dos pontos possiveis = pontos / (cadastrados x TETO), recalculada a cada cadastro
chk(rk['teto'] == TETO and all(abs(c['pct'] - (100 * c['pontos'] / (c['pessoas'] * TETO) if c['pessoas'] else 0)) <= 0.051
                              for c in rk['cidades']), 'sede: % dos pontos possiveis')
api('cadastrar', {'email': 'cid@exemplo.com', 'nome': 'Cid', 'cidade': 'pelotas'})
s, rk2 = api('ranking')
c1, c2 = ({c['cidade']: c for c in x['cidades']} for x in (rk, rk2))
chk(c2['pelotas']['pessoas'] == 2 and c2['pelotas']['jogadores'] == 1 and c2['pelotas']['pontos'] == c1['pelotas']['pontos']
    and abs(c2['pelotas']['pct'] - c1['pelotas']['pct'] / 2) <= 0.1, 'cadastro novo sem pontos ja divide a sede')
medias = [c['pontos'] / c['pessoas'] if c['pessoas'] else 0 for c in rk2['cidades']]
chk(medias == sorted(medias, reverse=True) and rk2['participantes'] == 3, 'sedes ordenadas pela media')
s, r = api('me'); chk(s == 405, 'me sem POST')

# album: feed e contagens (o conteudo depende do album lido; aqui so o formato)
chk(set(rk['album']) >= {'fotos', 'videos', 'sem_vinculo'} and {'fotos', 'videos'} <= set(rk['cidades'][0]), 'ranking traz fotos e videos')
s, fd = api('feed'); chk(s == 200 and isinstance(fd['itens'], list) and isinstance(fd['mais'], bool) and 'fotos' in fd['album'], 'feed responde')
s, fd = api('feed&c=xx&de=-5'); chk(s == 200, 'feed ignora filtro invalido')
s, r = api('me', {'token': tok}); chk(s == 200 and set(r['midias']) == {'fotos', 'videos'}, 'me traz fotos e videos da pessoa')
s, r = api('feed', {}); chk(s == 200, 'feed aceita POST tambem')
try:
    web.open(B + 'album.php')
    chk(False, 'album.php bloqueado')
except urllib.error.HTTPError as e:
    chk(e.code == 403, 'album.php bloqueado')
for f in ('nucleo.php', 'desafios.php'):
    try:
        web.open(B + f)
        chk(False, f + ' bloqueado')
    except urllib.error.HTTPError as e:
        chk(e.code == 403, f + ' bloqueado')

# painel
op = abridor(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
html = op.open(B + 'admin.php', urllib.parse.urlencode({'senha': 'errada'}).encode()).read().decode()
chk('Senha errada' in html, 'admin senha errada')
html = op.open(B + 'admin.php', urllib.parse.urlencode({'senha': senha_admin()}).encode()).read().decode()
chk('ana.teste@exemplo.com' in html and '&lt;b&gt;Bia&lt;/b&gt;' in html, 'admin lista e escapa')
csrf = re.search(r'name="csrf" value="([^"]+)"', html).group(1)
op.open(B + 'admin.php', urllib.parse.urlencode({'csrf': csrf, 'acao': 'fechar'}).encode())
s, r = api('check', {'token': tok, 'desafio': ids[1], 'feito': True}); chk(s == 403, 'encerrado bloqueia check')
s, rk = api('ranking'); chk(rk['aberto'] is False, 'ranking mostra encerrado')
op.open(B + 'admin.php', urllib.parse.urlencode({'csrf': 'falso', 'acao': 'abrir'}).encode())
s, rk = api('ranking'); chk(rk['aberto'] is False, 'csrf falso nao reabre')
op.open(B + 'admin.php', urllib.parse.urlencode({'csrf': csrf, 'acao': 'abrir'}).encode())
csv = op.open(B + 'admin.php?csv=1').read().decode('utf-8-sig')
chk(csv.startswith('posicao;nome;email') and 'Ana Teste' in csv, 'csv')

# rodizio por sede: um desafio so se repete na sede depois que todos ja sairam nela.
# Porto Alegre esta vazia ate aqui; cada cadastro leva len(OBRIG) obrigatorios + o resto sorteado.
por_pessoa = 7 - len(OBRIG)
cheias, vistos = SORTEAVEIS // por_pessoa, []
for i in range(cheias):
    s, r = api('cadastrar', {'email': f'rodizio{i}@exemplo.com', 'nome': f'Rodizio {i}', 'cidade': 'poa'})
    vistos += [d['id'] for d in r['desafios'] if not d['obrigatorio']]
chk(len(vistos) == len(set(vistos)) == cheias * por_pessoa, f'rodizio: {len(vistos)} sorteios na sede sem repetir')
s, r = api('cadastrar', {'email': 'rodizio-ultimo@exemplo.com', 'nome': 'Rodizio Ultimo', 'cidade': 'poa'})
ids_ultimo = {d['id'] for d in r['desafios'] if not d['obrigatorio']}
chk(len(ids_ultimo - set(vistos)) == SORTEAVEIS - len(vistos), 'rodizio: quem vem depois leva primeiro os que ainda nao sairam na sede')
s, r = api('cadastrar', {'email': 'outra-sede@exemplo.com', 'nome': 'Outra Sede', 'cidade': 'sp'})
chk(len(r['desafios']) == 7, 'outra sede tem rodizio proprio')

print(f'{ok} ok, {len(falhas)} falhas')
sys.exit(1 if falhas else 0)
