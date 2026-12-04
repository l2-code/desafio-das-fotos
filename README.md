# Desafio das Fotos · Encontro L2

Web app da gincana de fotos do Encontro L2 de 05/12/2026, que acontece ao mesmo
tempo em Pelotas, Porto Alegre, São Paulo e online. Cada pessoa entra com o
e-mail, recebe desafios sorteados, posta as fotos no álbum compartilhado do
Google Fotos, marca o que já fez e acompanha o ranking de pessoas e de sedes.

No ar em https://l2code.com.br/fotos-encontro-2026/ (o endereço do QR code do
panfleto). O app é temporário: depois do evento o ranking é exportado e tudo é
apagado do servidor.

## Como funciona

1. A pessoa digita o e-mail. Se já tem cadastro, entra direto no perfil dela.
2. Se é nova, diz como quer ser chamada e escolhe a sede. Um link com
   `?c=pelotas`, `poa`, `sp` ou `online` já deixa a sede marcada.
3. O servidor sorteia 7 desafios do conjunto em `desafios.php`.
4. A pessoa posta a foto no álbum (botão da câmera) e marca o desafio. Os pontos
   são somados no servidor.
5. Quem completa todos ganha mais 3 desafios surpresa, até o conjunto acabar.
6. O ranking mostra as pessoas com mais pontos e a soma de cada sede, e se
   atualiza sozinho a cada minuto.

O e-mail é a chave do perfil: entrar com o mesmo e-mail em outro celular abre o
mesmo perfil. Não há senha nem confirmação do e-mail, de propósito: é um evento
interno de um dia. O e-mail nunca aparece no ranking, só no painel.

## Tecnologia

PHP 8.2 e SQLite (PDO), com HTML, CSS e JavaScript sem framework e sem build.
Roda na hospedagem compartilhada do site (HostGator, Apache com LSPHP), sem
banco externo nem serviço pago.

- O banco é um arquivo SQLite fora do `public_html`, criado sozinho na primeira
  requisição. Toda escrita roda numa transação `BEGIN IMMEDIATE`, o que basta
  para algumas centenas de pessoas marcando desafios ao mesmo tempo.
- `desafios.php` é sincronizado com o banco quando o arquivo muda. Dá para
  editar os desafios e reenviar só esse arquivo durante o evento, sem tirar o
  app do ar.
- A tela marca o desafio na hora e confirma com o servidor em seguida; se der
  erro, avisa e volta ao que está gravado no servidor.

## Arquivos

| Arquivo | Papel |
|---|---|
| `index.html`, `app.css`, `app.js` | A tela: entrada em 2 etapas, desafios e ranking |
| `api.php` | API em JSON (tabela abaixo) |
| `nucleo.php` | Regras do jogo, banco, sorteio e ranking. Constantes no topo: `SORTEIO_INICIAL`, `LIBERA_MAIS`, `ALBUM_URL`, sedes |
| `desafios.php` | O conjunto de desafios (id, emoji, título, descrição, pontos) |
| `admin.php` | Painel da organização |
| `.htaccess` | Bloqueia `nucleo.php` e `desafios.php` e define o cache |
| `logo.svg` | Logo da L2 |
| `dev/` | Para rodar localmente: `rodar.sh`, `router.php`, `config.exemplo.php` |
| `testes/` | `teste_api.py` (ponta a ponta) e `carga.py` (60 pessoas ao mesmo tempo) |
| `deploy/publicar.py` | Envio por FTPS e comparação com o servidor |

## API

`api.php?a=<ação>`. Fora `ranking`, tudo é POST com corpo JSON. Erros voltam
como `{"error": "mensagem"}` com o status HTTP correspondente.

| Ação | Corpo | Resposta |
|---|---|---|
| `entrar` | `{email}` | `{novo: true}` se o e-mail não existe; senão o token e o estado |
| `cadastrar` | `{email, nome, cidade}` | Token, quantos desafios foram sorteados e o estado. Repetir com o mesmo e-mail devolve o perfil que já existe |
| `me` | `{token}` | Estado: participante, pontos, desafios, quantos faltam liberar, se o jogo está aberto e o link do álbum |
| `check` | `{token, desafio, feito}` | Estado e os desafios liberados agora. 403 com o jogo encerrado, 404 se o desafio não é da pessoa |
| `ranking` (GET) | | Top de pessoas, pontos por sede, total de participantes e se está aberto |

O token (32 caracteres hexadecimais) fica no `localStorage` do celular. Um
token que não existe mais (banco zerado) devolve 401, e a tela volta para a
entrada.

## Dados

Pasta fora do site: `/home/<conta>/encontro2026_dados/`. Para usar outra, defina
a variável de ambiente `ENCONTRO_DADOS`. Ela guarda:

- `encontro.sqlite`: tabelas `participantes`, `desafios`, `sorteados` e `config`.
- `config.php`: `['admin_senha' => '...']`. Sem ele o painel fica desligado.
- `sessoes/`: sessões do painel.

## Painel

`admin.php`, com a senha do `config.php`. Mostra os totais e a lista completa,
com os e-mails. Ações:

- abrir ou encerrar o jogo (encerrado, ninguém marca mais nada);
- baixar o CSV, separado por `;` e com BOM para abrir direto no Excel;
- zerar tudo, digitando `ZERAR` para confirmar.

## Rodar localmente

Precisa de Docker. A imagem é a `php:8.2-cli`, a mesma versão da hospedagem.

```bash
cp dev/config.exemplo.php dev/config.php
```

Troque a senha em `dev/config.php` e rode:

```bash
sh dev/rodar.sh
```

O app abre em http://localhost:8032/fotos-encontro-2026/. O banco fica dentro
do contêiner e some quando ele para. As fontes não estão no repositório (veja
abaixo); para usá-las localmente, aponte `FONTES_DIR` para a pasta com os `.otf`:

```bash
FONTES_DIR=/caminho/das/fontes sh dev/rodar.sh
```

Com o servidor rodando e o banco vazio:

```bash
python3 testes/teste_api.py
```

```bash
python3 testes/carga.py
```

`teste_api.py` também aceita a URL de produção como argumento. Ele cria
participantes e encerra e reabre o jogo, então só rode antes do evento e zere
pelo painel depois. `carga.py` só roda no servidor local. Na última rodada:
26 verificações ok; 601 requisições em 0,8 s, sem erro, mediana de 14 ms.

## Publicar

`deploy/publicar.py` lê as credenciais do FTP de variáveis de ambiente (ou de
um `.env`, com `--env`). Sem argumentos, só compara os arquivos locais com os do
servidor.

```bash
python3 deploy/publicar.py --env /caminho/do/.env --enviar
```

Para enviar só um arquivo (por exemplo, depois de editar os desafios):

```bash
python3 deploy/publicar.py --env /caminho/do/.env --enviar desafios.php
```

Na primeira publicação, `--config` cria a pasta de dados e grava o `config.php`
com a senha de `ENCONTRO_ADMIN_SENHA`. As fontes vão para `fonts/` pelo FTP,
uma vez só.

## Fontes

Os títulos usam Neue Machina Ultrabold e o texto usa Circular Air Pro Book, as
fontes do site da L2. São licenciadas e por isso ficam fora do repositório: no
servidor, estão em `fonts/`, ao lado do app. Sem elas, o CSS cai nas fontes do
sistema.

## Histórico

A primeira versão era um web app no Google Apps Script, em que a pessoa se
identificava só pelo nome. Em 04/12/2026, véspera do evento, ela foi refeita
como este app em PHP, na hospedagem do site, com o e-mail como chave do perfil
para a mesma pessoa poder voltar de outro celular.

## Pendências

- [ ] **Lista de desafios incompleta.** `desafios.php` tem só os 10 desafios
  que apareciam no app antigo; a lista inteira está no Apps Script. Com 10,
  todo mundo termina com os mesmos (7 sorteados e 3 liberados). Para completar,
  acrescente linhas com ids novos e reenvie só `desafios.php`.
- [ ] **App antigo no ar.** Arquivar a implantação do Apps Script, ou trocar a
  página dele por um link para cá, para ninguém pontuar no lugar errado.

## Depois do evento

1. No painel, baixar o CSV (ranking com e-mails).
2. Apagar pelo FTP `/public_html/fotos-encontro-2026/` e `/encontro2026_dados/`.
3. Tirar `ENCONTRO_ADMIN_SENHA` do `.env`.
