<?php

// Parâmetros da simulação. Nenhum valor de meta é fixo: a meta é sempre informada por lote.
return [
    'ciclo_nominal' => 2.0,   // segundos por caixa (referência para o cálculo de rendimento)
    'colunas'       => 3,     // caixas por linha no palete
    'linhas'        => 2,     // linhas por camada
    'camadas'       => 3,     // camadas por palete => capacidade = 3 x 2 x 3 = 18 caixas
    'prob_falha'    => 0.015, // chance de falha aleatória por caixa produzida (simulação)
    'pin'           => env('TRANSPALLET_PIN', '1234'), // usuário autorizado a alterar a meta com lote ativo
];
