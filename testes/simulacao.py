#!/usr/bin/env python3
"""Simula o evento no app LOCAL: cadastros por sede, rodizio dos desafios e pontuacao maxima.

    python3 testes/simulacao.py [URL] [--paralelo N]

Precisa de banco VAZIO (servidor local recem-iniciado: dev/rodar.sh). So roda em localhost.
Sem --paralelo, cadastra uma pessoa por vez (sedes misturadas) e mostra exatamente quando os
desafios comecam a se repetir em cada sede. Com --paralelo N, cadastra N ao mesmo tempo, como
na hora do QR code, e confere se o rodizio continua equilibrado.
Depois todos jogam ate o fim: marcam tudo, ganham +3, marcam de novo, ate acabar o conjunto.
"""
import collections
import concurrent.futures
import itertools
import json
import os
import random
import re
import sys
import urllib.parse
import urllib.request

args = [a for a in sys.argv[1:] if not a.startswith('--')]
PARALELO = int(sys.argv[sys.argv.index('--paralelo') + 1]) if '--paralelo' in sys.argv else 0
if PARALELO:
    args = [a for a in args if a != str(PARALELO)]
B = (args[0] if args else 'http://127.0.0.1:8032/fotos-encontro-2026/').rstrip('/') + '/'
if urllib.parse.urlparse(B).hostname not in ('127.0.0.1', 'localhost'):
    sys.exit('A simulacao cria 45 cadastros: so roda no servidor local.')

SEDES = {'pelotas': 15, 'poa': 10, 'sp': 20}
NOMES = {'pelotas': 'Pelotas', 'poa': 'Porto Alegre', 'sp': 'São Paulo'}
random.seed(20261205)

# conjunto de desafios lido do proprio desafios.php
linhas = [l for l in open(os.path.join(os.path.dirname(__file__), '..', 'desafios.php'), encoding='utf-8') if "'pontos' =>" in l]
PONTOS = {int(re.search(r"'id' => (\d+)", l).group(1)): int(re.search(r"'pontos' => (\d+)", l).group(1)) for l in linhas}
OBRIG = {int(re.search(r"'id' => (\d+)", l).group(1)) for l in linhas if "'obrigatorio' => true" in l}
SORTEAVEIS = set(PONTOS) - OBRIG
TETO = sum(PONTOS.values())

falhas = []


def chk(cond, msg):
    if not cond:
        falhas.append(msg)
        print('  FALHA:', msg)


def api(acao, corpo=None):
    url = B + 'api.php?a=' + acao
    req = urllib.request.Request(url, json.dumps(corpo).encode() if corpo is not None else None,
                                 {'Content-Type': 'application/json'})
    with urllib.request.urlopen(req, timeout=30) as r:
        return json.loads(r.read())


s = api('ranking')
if s['participantes']:
    sys.exit(f"O banco local ja tem {s['participantes']} cadastros. Reinicie o servidor local (banco vazio).")

print(f'Conjunto: {len(PONTOS)} desafios ({len(OBRIG)} obrigatorio, {len(SORTEAVEIS)} no sorteio), {TETO} pontos ao todo.')
print(f"Sedes: {', '.join(f'{NOMES[k]} {n}' for k, n in SEDES.items())} pessoas"
      f"{f' · cadastros {PARALELO} ao mesmo tempo' if PARALELO else ' · cadastros um por vez'}.\n")

# ------------------------------------------------------------------ cadastros
fila = [(sede, i) for sede, n in SEDES.items() for i in range(1, n + 1)]
random.shuffle(fila)


def cadastrar(item):
    sede, i = item
    r = api('cadastrar', {'email': f'sim-{sede}-{i}@exemplo.com', 'nome': f'{NOMES[sede]} {i}', 'cidade': sede})
    return {'sede': sede, 'nome': f'{NOMES[sede]} {i}', 'token': r['token'], 'inicial': [d['id'] for d in r['desafios']],
            'pontos_iniciais': sum(d['pontos'] for d in r['desafios'])}


if PARALELO:
    with concurrent.futures.ThreadPoolExecutor(PARALELO) as ex:
        pessoas = list(ex.map(cadastrar, fila))
else:
    pessoas = [cadastrar(x) for x in fila]

print('== Sorteio inicial ==')
for p in pessoas:
    chk(len(p['inicial']) == 7, f"{p['nome']}: {len(p['inicial'])} desafios no cadastro")
    chk(p['inicial'][0] in OBRIG, f"{p['nome']}: obrigatorio nao veio primeiro")
    chk(len(set(p['inicial'])) == len(p['inicial']), f"{p['nome']}: desafio repetido na propria lista")
    chk(not (set(p['inicial'][1:]) & OBRIG), f"{p['nome']}: obrigatorio duplicado")

for sede in SEDES:
    grupo = [p for p in pessoas if p['sede'] == sede]
    vezes = collections.Counter()
    primeira_repeticao, desequilibrio = None, 0
    for n, p in enumerate(grupo, 1):
        sorteados = [d for d in p['inicial'] if d not in OBRIG]
        if primeira_repeticao is None and any(vezes[d] for d in sorteados):
            primeira_repeticao = (n, sum(1 for d in SORTEAVEIS if vezes[d] == 0))
        vezes.update(sorteados)
        # rodizio: ninguem pode ter um desafio repetido enquanto outro ainda nao saiu na sede
        if not PARALELO:
            desequilibrio = max(desequilibrio, max(vezes[d] for d in SORTEAVEIS) - min(vezes[d] for d in SORTEAVEIS))
    contagem = collections.Counter(vezes[d] for d in SORTEAVEIS)
    sets = [set(p['inicial']) - OBRIG for p in grupo]
    sobreposicao = [len(a & b) for a, b in itertools.combinations(sets, 2)]
    sozinhos = sum(1 for i, a in enumerate(sets) if all(not (a & b) for j, b in enumerate(sets) if j != i))
    iguais = sum(1 for a, b in itertools.combinations(sets, 2) if a == b)
    pts = [p['pontos_iniciais'] for p in grupo]
    print(f"\n{NOMES[sede]} ({len(grupo)} pessoas, {6 * len(grupo)} sorteios):")
    if PARALELO:
        print('  cadastros simultaneos: a ordem real no servidor nao e conhecida, so o equilibrio final conta')
    elif primeira_repeticao:
        print(f"  primeira repeticao: na {primeira_repeticao[0]}a pessoa, que levou os {primeira_repeticao[1]} desafios "
              f"que ainda nao tinham saido e completou com repetidos")
    else:
        print('  nenhum desafio repetido')
    print(f"  cobertura: {sum(1 for d in SORTEAVEIS if vezes[d])} de {len(SORTEAVEIS)} desafios sairam; "
          + ', '.join(f'{q} desafios sairam {k}x' for k, q in sorted(contagem.items())))
    if not PARALELO:
        print(f"  diferenca maxima entre o mais e o menos sorteado, a cada cadastro: {desequilibrio}")
    print(f"  pessoas sem nenhum desafio em comum com outra da sede: {sozinhos} de {len(grupo)}; "
          f"maior sobreposicao entre duas pessoas: {max(sobreposicao) if sobreposicao else 0} de 6; "
          f"listas identicas: {iguais}")
    print(f"  pontos possiveis so com os 7 iniciais: min {min(pts)}, media {sum(pts) / len(pts):.0f}, max {max(pts)}")
    spread = max(vezes[d] for d in SORTEAVEIS) - min(vezes[d] for d in SORTEAVEIS)
    chk(spread <= 1, f'{NOMES[sede]}: rodizio desequilibrado no fim dos cadastros (diferenca {spread})')
    if not PARALELO:
        chk(desequilibrio <= 1, f'{NOMES[sede]}: rodizio desequilibrado durante os cadastros')
        n_sem_repetir = len(SORTEAVEIS) // 6
        chk(primeira_repeticao is None or primeira_repeticao[0] == n_sem_repetir + 1,
            f'{NOMES[sede]}: repetiu antes de esgotar o conjunto')

# ------------------------------------------------------------------ jogando ate o fim
print('\n== Jogando ate acabar o conjunto (todos marcam tudo; +3 a cada lista completa) ==')
for p in pessoas:
    p['rodadas'], p['lista'], p['feitos'] = 0, list(p['inicial']), set()
ativos = list(pessoas)
while ativos:
    random.shuffle(ativos)                   # todo mundo jogando ao mesmo tempo, em ordem qualquer
    proximos = []
    for p in ativos:
        pendentes = [d for d in p['lista'] if d not in p['feitos']]
        novos = []
        for d in pendentes:
            r = api('check', {'token': p['token'], 'desafio': d, 'feito': True})
            p['feitos'].add(d)
            novos = [x['id'] for x in r['liberados']]
        p['rodadas'] += 1
        p['pontos'] = r['pontos'] if pendentes else p.get('pontos', 0)
        if novos:
            chk(len(novos) == min(3, len(set(PONTOS) - set(p['lista']))), f"{p['nome']}: liberou {len(novos)}")
            chk(not (set(novos) & set(p['lista'])), f"{p['nome']}: liberou desafio que ja tinha")
            p['lista'] += novos
            proximos.append(p)
        else:
            chk(len(p['lista']) == len(PONTOS), f"{p['nome']}: parou com {len(p['lista'])} desafios")
    ativos = proximos

rk = api('ranking')
cid = {c['cidade']: c for c in rk['cidades']}
for sede, n in SEDES.items():
    grupo = [p for p in pessoas if p['sede'] == sede]
    pts = sorted(p['pontos'] for p in grupo)
    rod = {p['rodadas'] for p in grupo}
    print(f"\n{NOMES[sede]}: cada pessoa terminou com {len(grupo[0]['lista'])} desafios, "
          f"pontos min {pts[0]} / max {pts[-1]} (teto {TETO}); liberacoes ate acabar: {max(rod) - 1}")
    c = cid[sede]
    print(f"  ranking da sede: {c['pct']}% · {c['pontos']} pts · {c['pessoas']} cadastrados")
    chk(pts[0] == pts[-1] == TETO, f'{NOMES[sede]}: alguem nao chegou ao teto')
    chk(c['pct'] == 100 and c['pontos'] == n * TETO and c['pessoas'] == n, f'{NOMES[sede]}: ranking da sede errado')

print(f"\n{len(falhas)} falhas" if falhas else '\nTudo certo: nenhuma falha.')
sys.exit(1 if falhas else 0)
