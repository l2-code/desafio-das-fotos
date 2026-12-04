#!/usr/bin/env python3
"""Publica o app na HostGator por FTPS.

    python3 deploy/publicar.py                        # so compara local x servidor, nao envia nada
    python3 deploy/publicar.py --enviar               # envia todos os arquivos do app (index.html por ultimo)
    python3 deploy/publicar.py --enviar desafios.php  # envia so os arquivos citados
    python3 deploy/publicar.py --config               # grava config.php na pasta de dados (primeira vez)

Credenciais por variavel de ambiente, ou --env ARQUIVO com linhas CHAVE=valor:
L2CODE_FTP_HOST, L2CODE_FTP_USUARIO, L2CODE_FTP_SENHA, L2CODE_FTP_PORTA (padrao 21),
L2CODE_FTP_PASTA (padrao /public_html) e, para --config, ENCONTRO_ADMIN_SENHA.
As fontes (fonts/) nao estao no repositorio e nao sao enviadas por aqui.
"""
import argparse
import ftplib
import io
import os
import re
import ssl
import sys

APP = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
# Ordem de envio: backend e estaticos primeiro, index.html por ultimo.
ARQUIVOS = ['desafios.php', 'album.php', 'nucleo.php', 'api.php', 'admin.php', 'app.css', 'app.js', '.htaccess', 'logo.svg', 'index.html']
PASTA_SITE = 'fotos-encontro-2026'
PASTA_DADOS = '/encontro2026_dados'


def carregar_env(caminho):
    env = dict(os.environ)
    if caminho:
        for linha in open(caminho, encoding='utf-8'):
            m = re.match(r'\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$', linha)
            if m:
                env.setdefault(m.group(1), m.group(2).strip('"\''))
    return env


def conectar(env):
    cafile = '/etc/ssl/cert.pem' if os.path.exists('/etc/ssl/cert.pem') else None
    ctx = ssl.create_default_context(cafile=cafile)
    # O certificado do FTP da HostGator e de *.prodns.com.br, nao do dominio do site:
    # a cadeia e validada, so o nome nao confere.
    ctx.check_hostname = False
    f = ftplib.FTP_TLS(context=ctx, timeout=60)
    f.connect(env['L2CODE_FTP_HOST'], int(env.get('L2CODE_FTP_PORTA') or 21))
    f.login(env['L2CODE_FTP_USUARIO'], env['L2CODE_FTP_SENHA'])
    f.prot_p()
    return f


def baixar(f, caminho):
    buf = io.BytesIO()
    try:
        f.retrbinary(f'RETR {caminho}', buf.write)
    except ftplib.error_perm:
        return None
    return buf.getvalue()


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--env', help='arquivo .env com as credenciais')
    ap.add_argument('--enviar', nargs='*', metavar='ARQUIVO', help='envia os arquivos (todos, se nenhum for citado)')
    ap.add_argument('--config', action='store_true', help='grava config.php com ENCONTRO_ADMIN_SENHA na pasta de dados')
    args = ap.parse_args()

    env = carregar_env(args.env)
    f = conectar(env)
    base = (env.get('L2CODE_FTP_PASTA') or '/public_html').rstrip('/') + '/' + PASTA_SITE

    if args.config:
        senha = env.get('ENCONTRO_ADMIN_SENHA', '')
        if not re.fullmatch(r'[A-Za-z0-9_-]{12,}', senha):
            sys.exit('ENCONTRO_ADMIN_SENHA precisa ter 12+ caracteres, so letras, numeros, - e _.')
        try:
            f.mkd(PASTA_DADOS)
        except ftplib.error_perm:
            pass  # ja existe
        f.storbinary(f'STOR {PASTA_DADOS}/config.php', io.BytesIO(f"<?php\nreturn ['admin_senha' => '{senha}'];\n".encode()))
        for alvo, modo in ((f'{PASTA_DADOS}/config.php', '600'), (PASTA_DADOS, '700')):
            try:
                f.sendcmd(f'SITE CHMOD {modo} {alvo}')
            except ftplib.error_perm as e:
                print('chmod falhou:', alvo, e)
        print('config.php gravado em', PASTA_DADOS)

    if args.enviar is not None:
        nomes = args.enviar or ARQUIVOS
        fora = sorted(set(nomes) - set(ARQUIVOS))
        if fora:
            sys.exit(f'Nao sao arquivos do app: {", ".join(fora)}')
        for nome in sorted(set(nomes), key=ARQUIVOS.index):
            with open(os.path.join(APP, nome), 'rb') as fh:
                f.storbinary(f'STOR {base}/{nome}', fh)
            print('enviado', nome)

    print(f'{base}:')
    for nome in ARQUIVOS:
        local = open(os.path.join(APP, nome), 'rb').read()
        remoto = baixar(f, f'{base}/{nome}')
        estado = 'igual' if remoto == local else ('falta no servidor' if remoto is None else 'DIFERENTE')
        print(f'  {nome:14} {len(local):>7} B  {estado}')
    f.quit()


if __name__ == '__main__':
    main()
