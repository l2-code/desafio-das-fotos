# Desafio das Fotos · Encontro L2

Web app da gincana de fotos do Encontro L2 de 05/12/2026, que acontece ao mesmo
tempo em Pelotas, Porto Alegre e São Paulo (o Online saiu da gincana em
05/12). Cada pessoa entra com o e-mail, recebe desafios sorteados, posta as fotos no álbum compartilhado do
Google Fotos, marca o que já fez e acompanha o ranking de pessoas e de sedes. A
aba Feed mostra o que foi postado no álbum, e cada pessoa e cada sede vê quantas
fotos e vídeos postou.

No ar em https://l2code.com.br/fotos-encontro-2026/ (o endereço do QR code do
panfleto). O app é temporário: depois do evento o ranking é exportado e tudo é
apagado do servidor.

## Como funciona

1. A pessoa digita o e-mail. Se já tem cadastro, entra direto no perfil dela.
2. Se é nova, diz como quer ser chamada e escolhe a sede. Um link com
   `?c=pelotas`, `poa` ou `sp` já deixa a sede marcada.
3. A pessoa recebe 7 desafios de `desafios.php`: o obrigatório ("Tire uma foto
   sua no evento"), que todo mundo tem e fica sempre no topo da lista, e 6
   sorteados em **rodízio pela sede**: sai primeiro o desafio que menos saiu na
   sede da pessoa, então um desafio só se repete na sede depois que todos já
   saíram lá; entre os empatados, a escolha é aleatória. Cada sede tem o seu
   rodízio. Quem se cadastrou antes de o obrigatório existir ganha ele ao abrir
   o app.
4. A pessoa posta a foto no álbum (botão da câmera) e marca o desafio. Os pontos
   são somados no servidor.
5. Quem completa todos ganha mais 3 desafios surpresa, até o conjunto acabar.
6. O ranking mostra as pessoas com mais pontos e a disputa das sedes, e se
   atualiza sozinho a cada 30 s. A sede é medida pela média, para a maior não
   ganhar só pelo tamanho: **% = pontos da sede ÷ (cadastrados da sede × pontos
   possíveis por pessoa)**. Os pontos possíveis são a soma dos desafios ativos
   (hoje 1.225, com 51 desafios). Cada cadastro novo entra na conta da sede na hora, mesmo antes de
   pontuar, então quem se cadastra e não joga puxa a média da sede para baixo.
   O card mostra a %, os pontos e os cadastrados; o ranking de pessoas não muda.
7. A aba Feed mostra as fotos e vídeos do álbum, dos mais novos para os mais
   antigos, com o nome e a sede de quem postou e filtro por sede. A contagem de
   fotos e vídeos aparece ao lado dos pontos, nos Desafios (da pessoa) e no
   Ranking (por sede). Ela é um indicador: não vale pontos.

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

## Feed do álbum

A API oficial do Google Fotos não lê mais álbuns criados fora do próprio app.
Então o servidor lê a página pública do link de compartilhamento, a mesma que
qualquer pessoa com o link vê, e guarda fotos, vídeos e quem postou no banco.

- A leitura acontece depois de responder a `ranking`, `feed` ou `me`, no máximo
  a cada 30 s (`ALBUM_INTERVALO`), e só um processo lê por vez. Como a tela
  também busca de novo a cada 30 s (`POLL_MS` em `app.js`), uma foto postada
  aparece em até um minuto. Sem ninguém usando o app, nada é lido. Quem fez a requisição não espera:
  na hospedagem a conexão fecha antes da leitura.
- A página traz só o primeiro lote do álbum. Com o álbum ordenado por
  "Adicionadas recentemente" (configuração do álbum no Google Fotos), cada
  leitura pega as novas e o banco guarda tudo o que já viu. Quando a página traz
  o álbum inteiro, o que foi apagado no álbum também sai do banco.
- O feed segue a ordem em que as fotos entraram no álbum, não a data em que
  foram tiradas: uma foto antiga postada agora aparece no topo.
- Se a leitura falhar (Google fora, página com outro formato), o erro aparece no
  painel e o resto do app segue igual, com o que já foi lido.

**Quem postou.** O álbum mostra o nome e a foto do perfil do Google de quem
postou, nunca o e-mail. O servidor liga cada perfil do Google ao cadastro mais
parecido, comparando:

- o nome do Google com o nome do cadastro, sem acentos, aceitando apelido pelo
  começo do nome (Leo e Leonardo, Gabi e Gabriela) e erro de digitação (Luis e
  Luiz);
- o nome do Google com o e-mail (`leroi.oliveira`, `loliveira`,
  `leroioliveira90`). Um e-mail que começa pelo mesmo nome mas segue com outro
  sobrenome (`ana.souza` contra "Ana Beatriz") derruba a nota.

O vínculo exige nota mínima de 72%, e cada cadastro fica com o perfil que mais
se parece com ele. Empate entre dois cadastros fica sem vínculo. Os vínculos são
refeitos a cada leitura e a cada cadastro novo (quem já tinha postado vê as
fotos contadas logo depois de se cadastrar). No painel dá para ligar um perfil
à mão, marcar "ninguém" ou voltar ao automático; o manual sempre vale.

## Arquivos

| Arquivo | Papel |
|---|---|
| `index.html`, `app.css`, `app.js` | A tela: entrada em 2 etapas, desafios e ranking |
| `api.php` | API em JSON (tabela abaixo) |
| `nucleo.php` | Regras do jogo, banco, sorteio e ranking. Constantes no topo: `SORTEIO_INICIAL`, `LIBERA_MAIS`, `ALBUM_URL`, sedes |
| `album.php` | Leitura do álbum, vínculo perfil do Google → cadastro, contagens e feed. Constantes: `ALBUM_INTERVALO`, `VINCULO_MINIMO` |
| `desafios.php` | O conjunto de desafios (id, emoji, título, descrição, pontos) |
| `admin.php` | Painel da organização |
| `.htaccess` | Bloqueia `nucleo.php`, `desafios.php` e `album.php` e define o cache |
| `logo.svg` | Logo da L2 |
| `dev/` | Para rodar localmente: `rodar.sh`, `router.php`, `config.exemplo.php` |
| `testes/` | `teste_api.py` (ponta a ponta), `carga.py` (60 pessoas ao mesmo tempo), `simulacao.py` (o evento inteiro: 15/10/20 pessoas por sede, rodízio e pontuação máxima), `teste_album.php` (vínculo, contagens e feed) e `album_exemplo.php` (álbum falso no formato do Google) |
| `deploy/publicar.py` | Envio por FTPS e comparação com o servidor |

## API

`api.php?a=<ação>`. Fora `ranking` e `feed`, tudo é POST com corpo JSON. Erros voltam
como `{"error": "mensagem"}` com o status HTTP correspondente.

| Ação | Corpo | Resposta |
|---|---|---|
| `entrar` | `{email}` | `{novo: true}` se o e-mail não existe; senão o token e o estado |
| `cadastrar` | `{email, nome, cidade}` | Token, quantos desafios foram sorteados e o estado. Repetir com o mesmo e-mail devolve o perfil que já existe |
| `me` | `{token}` | Estado: participante, pontos, desafios, quantos faltam liberar, se o jogo está aberto, o link do álbum e as fotos e vídeos da pessoa |
| `check` | `{token, desafio, feito}` | Estado e os desafios liberados agora. 403 com o jogo encerrado, 404 se o desafio não é da pessoa |
| `ranking` (GET) | | Top de pessoas; por sede, `pct` (ordem do ranking), `pontos`, `pessoas` (cadastrados), `jogadores` (pontuando), fotos e vídeos; `teto` (pontos possíveis por pessoa), total de participantes, se está aberto e os totais do álbum |
| `feed` (GET) | `?c=<sede>&de=<n>` | 48 itens a partir do `de`: imagem, se é vídeo, autor, sede e link no Google Fotos; `mais` se há outra página |

O token (32 caracteres hexadecimais) fica no `localStorage` do celular. Um
token que não existe mais (banco zerado) devolve 401, e a tela volta para a
entrada.

## Dados

Pasta fora do site: `/home/<conta>/encontro2026_dados/`. Para usar outra, defina
a variável de ambiente `ENCONTRO_DADOS`. Ela guarda:

- `encontro.sqlite`: tabelas `participantes`, `desafios`, `sorteados` e `config`;
  do álbum, `album_pessoas`, `album_itens` e `vinculos`. Um banco da versão
  anterior ganha as tabelas novas sozinho.
- `config.php`: `['admin_senha' => '...']`. Sem ele o painel fica desligado.
- `sessoes/`: sessões do painel.

## Painel

`admin.php`, com a senha do `config.php`. Mostra os totais e a lista completa,
com os e-mails. Ações:

- abrir ou encerrar o jogo (encerrado, ninguém marca mais nada);
- baixar o CSV, separado por `;` e com BOM para abrir direto no Excel;
- zerar tudo, digitando `ZERAR` para confirmar (o que veio do álbum fica);
- ler o álbum na hora e ver a última leitura e a última falha;
- ver cada perfil do Google com as fotos e vídeos dele, o cadastro ligado e a
  nota, e corrigir o vínculo.

O CSV também traz as fotos e vídeos de cada pessoa.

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

Para ver o feed com conteúdo sem depender do Google, use o álbum de exemplo
(as imagens são quadrados numerados desenhados pelo servidor local):

```bash
ALBUM_EXEMPLO=1 sh dev/rodar.sh
```

Com o servidor rodando e o banco vazio:

```bash
python3 testes/teste_api.py
```

```bash
python3 testes/carga.py
```

A simulação do evento cadastra 15 pessoas em Pelotas, 10 em Porto Alegre e 20
em São Paulo, mostra quando os desafios começam a se repetir em cada sede e
joga até acabar o conjunto, conferindo que todo mundo chega ao teto de pontos.
Só roda em localhost e precisa de banco vazio a cada execução (reinicie o
servidor). Com `--paralelo 10`, faz os cadastros 10 ao mesmo tempo:

```bash
python3 testes/simulacao.py
```

Os testes do álbum rodam sem servidor, com banco temporário:

```bash
docker run --rm -v "$PWD:/app:ro" php:8.2-cli php /app/testes/teste_album.php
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

- [x] **Lista de desafios do evento** entrou em 05/12: 51 desafios em quatro
  grupos (Momentos do evento, Pessoas, Divertidos, Vídeo curto), 1.225 pontos
  ao todo. Quatro do app antigo continuaram com o mesmo id e o texto novo (2, 3,
  6 e 7); os outros seis saíram do sorteio, mas quem já os tinha continua com eles.
- [x] **Formato das fotos conferido** em 04/12 com duas fotos reais: quem postou
  (`item[6]`), data de entrada no álbum (`item[5]`), tamanho e link lidos certo,
  e o vínculo automático ligou as fotos ao cadastro.
- [x] **Vídeo conferido** em 04/12 com um vídeo real: a chave `76647426` nos
  metadados marca vídeo. Live Photos do iPhone (chave `146008172`) contam como
  foto, e uma foto comum de outra conta também saiu certa.
- [x] **Cadastros zerados** em 04/12/2026 às 15h05, pelo painel (7 cadastros de
  teste, 14 desafios marcados). Jogo aberto, ranking em zero.
- [ ] **Álbum com 1 foto** postada às 13h15 por "Patricia". Se for teste, tirar do
  álbum: some do app na leitura seguinte. Se ficar, conta para a sede dela
  quando ela se cadastrar.
- [ ] **Ordem do álbum.** Deixar o álbum em "Adicionadas recentemente" no Google
  Fotos, para a leitura sempre pegar as novas.
- [ ] **App antigo no ar.** Arquivar a implantação do Apps Script, ou trocar a
  página dele por um link para cá, para ninguém pontuar no lugar errado.

## Depois do evento

1. No painel, baixar o CSV (ranking com e-mails).
2. Apagar pelo FTP `/public_html/fotos-encontro-2026/` e `/encontro2026_dados/`.
3. Tirar `ENCONTRO_ADMIN_SENHA` do `.env`.
