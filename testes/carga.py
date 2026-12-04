#!/usr/bin/env python3
"""Teste de carga: 60 pessoas ao mesmo tempo (cadastro, 7 checks cada, ranking no meio).

    python3 testes/carga.py [URL]     # padrao: http://127.0.0.1:8032/fotos-encontro-2026/

So para rodar localmente: cria 60 participantes falsos no banco.
"""
import json
import random
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from concurrent.futures import ThreadPoolExecutor

URL = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8032/fotos-encontro-2026/').rstrip('/') + '/'
if urllib.parse.urlparse(URL).hostname not in ('127.0.0.1', 'localhost'):
    sys.exit('carga.py e so para o servidor local: ele enche o banco de participantes falsos.')
B = URL + 'api.php?a='
tempos, erros = [], []


def api(a, body=None):
    t = time.time()
    req = urllib.request.Request(B + a, data=None if body is None else json.dumps(body).encode(),
                                 method='GET' if body is None else 'POST')
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            d = json.load(r)
    except urllib.error.HTTPError as e:
        d = {'error': f'{e.code}'}
    except Exception as e:
        d = {'error': str(e)[:60]}
    tempos.append(time.time() - t)
    if 'error' in d:
        erros.append((a, d['error']))
    return d


def pessoa(i):
    cidade = random.choice(['pelotas', 'poa', 'sp', 'online'])
    r = api('cadastrar', {'email': f'p{i}@carga.test', 'nome': f'Pessoa {i}', 'cidade': cidade})
    return r['token'], [d['id'] for d in r['desafios']]


with ThreadPoolExecutor(30) as ex:
    t0 = time.time()
    gente = list(ex.map(pessoa, range(60)))
    jobs = [(tok, d) for tok, ids in gente for d in ids]
    random.shuffle(jobs)
    fut = [ex.submit(api, 'check', {'token': tok, 'desafio': d, 'feito': True}) for tok, d in jobs]
    fut += [ex.submit(api, 'ranking') for _ in range(60)]
    [f.result() for f in fut]
    total = time.time() - t0

rk = api('ranking')
liberaram = sum(1 for tok, _ in gente if len(api('me', {'token': tok})['desafios']) == 10)
tempos.sort()
print(f'{len(tempos)} requisicoes em {total:.1f}s | erros: {len(erros)} {erros[:3]}')
print(f'tempo por requisicao: mediana {tempos[len(tempos) // 2] * 1000:.0f} ms, '
      f'p95 {tempos[int(len(tempos) * .95)] * 1000:.0f} ms, max {tempos[-1] * 1000:.0f} ms')
print(f'ranking: {rk["participantes"]} participantes, {len(rk["top"])} pontuando; liberaram +3: {liberaram}/60')
