<?php

declare(strict_types=1);

return [
    'ai' => [
        // "Definir com IA" no Dicionário. Desligado, o botão avisa e nenhuma chamada sai.
        'enabled' => (bool) env('CONCEITOS_AI_ENABLED', true),
        // Cliques por usuário por dia; cada clique faz 2 chamadas (definição técnica e simples).
        'daily_limit_per_user' => 20,
    ],
];
