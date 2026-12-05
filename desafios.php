<?php
// Conjunto de desafios do sorteio. Pode editar durante o evento: o app relê
// este arquivo quando ele muda. Nao reaproveite um id para outro desafio;
// para tirar um desafio do sorteio, apague a linha (quem ja tem continua com ele).
//
// Lista do evento (05/12/2026): um obrigatorio e 51 em quatro grupos. Os ids 2, 3, 6 e 7 sao os
// mesmos desafios do app antigo com o texto novo, para quem ja marcou nao fazer
// de novo. Os ids 1, 4, 5, 8, 9 e 10 sairam do sorteio. Os novos vao de 11 em diante.
// Variaveis, e nao const: o arquivo e lido de novo a cada mudanca.
$momentos = 'Momentos do evento';
$pessoas = 'Pessoas';
$divertidos = 'Divertidos';
$video = 'Vídeo curto';

return [
    // Obrigatorio: entra para todos, sempre no topo da lista, fora do sorteio.
    ['id' => 58, 'emoji' => '🤳', 'pontos' => 15, 'titulo' => 'Tire uma foto sua no evento', 'descricao' => 'Seu primeiro desafio', 'obrigatorio' => true],

    // Os demais saem em rodizio por sede (nucleo.php, sortear).
    // Momentos do evento
    ['id' => 11, 'emoji' => '🥂', 'pontos' => 20, 'titulo' => 'O brinde com espumante', 'descricao' => $momentos],
    ['id' => 12, 'emoji' => '🍾', 'pontos' => 20, 'titulo' => 'As taças subindo no brinde', 'descricao' => $momentos],
    ['id' => 13, 'emoji' => '🚪', 'pontos' => 15, 'titulo' => 'Alguém chegando no evento', 'descricao' => $momentos],
    ['id' => 14, 'emoji' => '🖥️', 'pontos' => 15, 'titulo' => 'A tela conectada com as outras sedes', 'descricao' => $momentos],
    ['id' => 15, 'emoji' => '🎤', 'pontos' => 20, 'titulo' => 'Um gestor falando', 'descricao' => $momentos],
    ['id' => 16, 'emoji' => '🤣', 'pontos' => 25, 'titulo' => 'A plateia rindo durante uma história', 'descricao' => $momentos],
    ['id' => 17, 'emoji' => '🧠', 'pontos' => 25, 'titulo' => 'A equipe da sua sede no quiz da L2', 'descricao' => $momentos],
    ['id' => 18, 'emoji' => '🎉', 'pontos' => 30, 'titulo' => 'A comemoração de uma resposta certa no quiz', 'descricao' => $momentos],
    ['id' => 19, 'emoji' => '🙈', 'pontos' => 30, 'titulo' => 'A cara de quem errou a pergunta do quiz', 'descricao' => $momentos],
    ['id' => 20, 'emoji' => '☁️', 'pontos' => 15, 'titulo' => 'A nuvem de gratidão na tela', 'descricao' => $momentos],
    ['id' => 21, 'emoji' => '🗣️', 'pontos' => 15, 'titulo' => 'Alguém contando algo', 'descricao' => $momentos],
    ['id' => 22, 'emoji' => '👏', 'pontos' => 20, 'titulo' => 'Um aplauso coletivo', 'descricao' => $momentos],
    ['id' => 23, 'emoji' => '🏷️', 'pontos' => 15, 'titulo' => 'A logo da L2 em algum canto do evento', 'descricao' => $momentos],
    ['id' => 24, 'emoji' => '🎈', 'pontos' => 10, 'titulo' => 'Um detalhe da decoração', 'descricao' => $momentos],
    ['id' => 25, 'emoji' => '🍽️', 'pontos' => 10, 'titulo' => 'Uma comida', 'descricao' => $momentos],

    // Pessoas
    ['id' => 26, 'emoji' => '🐣', 'pontos' => 35, 'titulo' => 'A pessoa mais jovem do evento', 'descricao' => $pessoas],
    ['id' => 2,  'emoji' => '🤝', 'pontos' => 40, 'titulo' => 'Alguém que você só conhecia por videochamada', 'descricao' => $pessoas],
    ['id' => 27, 'emoji' => '🫂', 'pontos' => 25, 'titulo' => 'Um abraço de reencontro', 'descricao' => $pessoas],
    ['id' => 6,  'emoji' => '👥', 'pontos' => 40, 'titulo' => 'O grupo da sua sede completo', 'descricao' => $pessoas],
    ['id' => 28, 'emoji' => '👔', 'pontos' => 35, 'titulo' => 'Os gestores juntos numa foto', 'descricao' => $pessoas],
    ['id' => 29, 'emoji' => '🌱', 'pontos' => 30, 'titulo' => 'Alguém que entrou na L2 em 2026', 'descricao' => $pessoas],
    ['id' => 30, 'emoji' => '🏅', 'pontos' => 35, 'titulo' => 'A pessoa há mais tempo na L2 presente (que não seja o fundador)', 'descricao' => $pessoas],
    ['id' => 7,  'emoji' => '😂', 'pontos' => 25, 'titulo' => 'Alguém rindo de verdade', 'descricao' => $pessoas],
    ['id' => 31, 'emoji' => '💬', 'pontos' => 20, 'titulo' => 'Uma conversa animada longe do palco', 'descricao' => $pessoas],
    ['id' => 32, 'emoji' => '🍻', 'pontos' => 20, 'titulo' => 'Um brinde entre duas pessoas', 'descricao' => $pessoas],
    ['id' => 33, 'emoji' => '📷', 'pontos' => 15, 'titulo' => 'Alguém tirando foto de alguém', 'descricao' => $pessoas],
    ['id' => 34, 'emoji' => '🪑', 'pontos' => 15, 'titulo' => 'A plateia vista de costas', 'descricao' => $pessoas],
    ['id' => 35, 'emoji' => '🦘', 'pontos' => 30, 'titulo' => 'Um grupo pulando na foto', 'descricao' => $pessoas],
    ['id' => 36, 'emoji' => '🌟', 'pontos' => 20, 'titulo' => 'A melhor pose da tarde', 'descricao' => $pessoas],
    ['id' => 37, 'emoji' => '🤪', 'pontos' => 30, 'titulo' => 'Um time inteiro fazendo careta', 'descricao' => $pessoas],
    ['id' => 38, 'emoji' => '🌸', 'pontos' => 10, 'titulo' => 'Alguém vestindo algo rosa', 'descricao' => $pessoas],
    ['id' => 39, 'emoji' => '💚', 'pontos' => 10, 'titulo' => 'Alguém vestindo algo verde', 'descricao' => $pessoas],
    ['id' => 40, 'emoji' => '💙', 'pontos' => 10, 'titulo' => 'Alguém vestindo algo azul', 'descricao' => $pessoas],
    ['id' => 41, 'emoji' => '💜', 'pontos' => 10, 'titulo' => 'Alguém vestindo algo lilás', 'descricao' => $pessoas],
    ['id' => 42, 'emoji' => '🌫️', 'pontos' => 10, 'titulo' => 'Alguém vestindo algo cinza', 'descricao' => $pessoas],

    // Divertidos
    ['id' => 43, 'emoji' => '💃', 'pontos' => 25, 'titulo' => 'Alguém dançando', 'descricao' => $divertidos],
    ['id' => 44, 'emoji' => '💼', 'pontos' => 25, 'titulo' => 'Alguém falando de trabalho quando não devia', 'descricao' => $divertidos],
    ['id' => 45, 'emoji' => '📣', 'pontos' => 25, 'titulo' => 'Uma risada que dá para ouvir de longe', 'descricao' => $divertidos],
    ['id' => 46, 'emoji' => '🍰', 'pontos' => 20, 'titulo' => 'A mesa de comida mais disputada', 'descricao' => $divertidos],
    ['id' => 47, 'emoji' => '🍔', 'pontos' => 25, 'titulo' => 'Alguém com a boca cheia na foto', 'descricao' => $divertidos],
    ['id' => 48, 'emoji' => '🕵️', 'pontos' => 30, 'titulo' => 'Alguém tentando adivinhar a sua missão', 'descricao' => $divertidos],
    ['id' => 49, 'emoji' => '🤡', 'pontos' => 30, 'titulo' => 'A foto mais engraçada do dia', 'descricao' => $divertidos],
    ['id' => 50, 'emoji' => '🌙', 'pontos' => 40, 'titulo' => 'O último grupo de pé no fim do evento', 'descricao' => $divertidos],

    // Vídeos curtos
    ['id' => 51, 'emoji' => '🎬', 'pontos' => 25, 'titulo' => 'Um vídeo de 10 segundos da festa', 'descricao' => $video],
    ['id' => 3,  'emoji' => '🎥', 'pontos' => 35, 'titulo' => 'Um vídeo mandando um recado para outra sede', 'descricao' => $video],
    ['id' => 52, 'emoji' => '🔮', 'pontos' => 35, 'titulo' => 'Um vídeo de alguém dizendo o que espera de 2027', 'descricao' => $video],
    ['id' => 53, 'emoji' => '🏆', 'pontos' => 35, 'titulo' => 'Um vídeo de alguém contando o melhor momento de 2026', 'descricao' => $video],
    ['id' => 54, 'emoji' => '🎂', 'pontos' => 40, 'titulo' => 'Um vídeo com um recado para os 10 anos da L2', 'descricao' => $video],
    ['id' => 55, 'emoji' => '🕺', 'pontos' => 30, 'titulo' => 'Um vídeo de alguém dançando', 'descricao' => $video],
    ['id' => 56, 'emoji' => '✨', 'pontos' => 20, 'titulo' => 'Um vídeo da decoração', 'descricao' => $video],
    ['id' => 57, 'emoji' => '😆', 'pontos' => 35, 'titulo' => 'Um vídeo curto contando algo engraçado que aconteceu no evento', 'descricao' => $video],
];
