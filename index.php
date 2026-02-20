<?php
require 'vendor/autoload.php';

use GuzzleHttp\Client;

// Função para ler entrada do terminal
function readStdin($prompt) {
    echo $prompt . ": ";
    return trim(fgets(STDIN));
}

// Recebe tokens
$tokenOrigem = readStdin("Token de origem");
$tokenDestino = readStdin("Token de destino");

// Cliente HTTP
$client = new Client([
    'base_uri' => 'https://mapi.storyblok.com/v1/',
    'headers' => [
        'Content-Type' => 'application/json'
    ]
]);

// 1) Listar spaces por token
function listarSpaces($client, $token) {
    $res = $client->get("spaces", [
        'headers' => [
            'Authorization' => $token
        ]
    ]);
    $body = json_decode($res->getBody(), true);
    return $body['spaces'] ?? [];
}

$spacesOrigem = listarSpaces($client, $tokenOrigem);
$spacesDestino = listarSpaces($client, $tokenDestino);

// Mostra lista simples
echo "Spaces Origem:\n";
foreach ($spacesOrigem as $i => $s) {
    echo "[$i] {$s['name']} (ID: {$s['id']})\n";
}
echo "Spaces Destino:\n";
foreach ($spacesDestino as $i => $s) {
    echo "[$i] {$s['name']} (ID: {$s['id']})\n";
}

// Seleção de indices
$idxOrigem = intval(readStdin("Escolha index do space de origem"));
$idxDestino = intval(readStdin("Escolha index do space de destino"));

// IDs finais
$spaceOrigemId = $spacesOrigem[$idxOrigem]['id'];
$spaceDestinoId = $spacesDestino[$idxDestino]['id'];

// 2) Listar todos os componentes do espaço de origem
$resComp = $client->get("spaces/$spaceOrigemId/components", [
    'headers' => [
        'Authorization' => $tokenOrigem
    ]
]);
$dataComp = json_decode($resComp->getBody(), true);
$components = $dataComp['components'] ?? [];

echo "Encontrados " . count($components) . " componentes no space de origem.\n";

$migrarComponents = readStdin("Deseja migrar os componentes? (s/n)");

if (strtolower($migrarComponents) === 's') {
    // 3) Loop para criar cada componente no destino
    foreach ($components as $comp) {
        // Remove campos imutáveis
        $payload = [
            "component" => [
                "name" => $comp['name'],
                "display_name" => $comp['display_name'] ?? $comp['name'],
                // schema completo (campos, tipos, etc)
                "schema" => $comp['schema'] ?? []
            ]
        ];

        echo "--------------------------------\n";
        echo "Componente: " . $comp['name'] . "\n";
        echo "Payload a ser enviado:\n";
        echo json_encode($payload, JSON_PRETTY_PRINT);
        echo "\n";

        $confirm = readStdin("Deseja criar este componente? (s/n)");

        if (strtolower($confirm) === 's') {
            echo "Criando componente: " . $comp['name'] . "\n";

            try {
                $res = $client->post("spaces/$spaceDestinoId/components", [
                    'headers' => [
                        'Authorization' => $tokenDestino
                    ],
                    'body' => json_encode($payload)
                ]);

                if ($res->getStatusCode() === 200 || $res->getStatusCode() === 201) {
                    echo "OK: {$comp['name']} criado.\n";
                } else {
                    echo "FALHA: {$comp['name']} - " . $res->getBody() . "\n";
                }
            } catch (\GuzzleHttp\Exception\ClientException $e) {
                echo "FALHA: {$comp['name']} - " . $e->getResponse()->getBody()->getContents() . "\n";
            }
        } else {
            echo "PULADO: {$comp['name']} não foi criado.\n";
        }
    }

    echo "Transferência de componentes concluída.\n";
} else {
    echo "Migração de componentes pulada.\n";
}

// 4) Listar e migrar stories do espaço de origem
echo "Listando stories no space de origem...\n";

$resStories = $client->get("spaces/$spaceOrigemId/stories", [
    'headers' => [
        'Authorization' => $tokenOrigem
    ],
    'query' => [
        'per_page' => 100
    ]
]);
$dataStories = json_decode($resStories->getBody(), true);
$stories = $dataStories['stories'] ?? [];

echo "Total de stories encontrados: " . count($stories) . "\n";

$migrarStories = readStdin("Deseja migrar os stories? (s/n)");

if (strtolower($migrarStories) === 's') {
    foreach ($stories as $story) {
        $resStory = $client->get("spaces/$spaceOrigemId/stories/{$story['id']}", [
            'headers' => [
                'Authorization' => $tokenOrigem
            ]
        ]);
        $story = json_decode($resStory->getBody(), true);
        $story = $story['story'];


        // Monta o payload básico para criar no destino
        $payloadStory = [
            "story" => [
                "name" => $story["name"],
                "slug" => $story["slug"],
                "parent_id" => 0,
                "content" => $story["content"] ?? []
            ],
            // Adiciona publish=1 se quiser publicar automaticamente
            // "publish" => 1
        ];

        echo "--------------------------------\n";
        echo "Story: " . $story['name'] . "\n";
        echo "Payload a ser enviado:\n";
        echo json_encode($payloadStory, JSON_PRETTY_PRINT);
        echo "\n";

        $confirm = readStdin("Deseja criar este story? (s/n)");

        if (strtolower($confirm) === 's') {
            echo "Criando story: " . $story["name"] . "\n";

            try {
                $resCreateStory = $client->post("spaces/$spaceDestinoId/stories", [
                    'headers' => [
                        'Authorization' => $tokenDestino
                    ],
                    'body' => json_encode($payloadStory)
                ]);

                if (in_array($resCreateStory->getStatusCode(), [200, 201])) {
                    echo "OK: story '{$story['name']}' criada no destino.\n";
                } else {
                    echo "ERRO ao criar story '{$story['name']}': "
                        . $resCreateStory->getBody() . "\n";
                }
            } catch (\GuzzleHttp\Exception\ClientException $e) {
                echo "FALHA: {$story['name']} - " . $e->getResponse()->getBody()->getContents() . "\n";
            }
        } else {
            echo "PULADO: {$story['name']} não foi criado.\n";
        }
    }

    echo "Migração de stories concluída.\n";
} else {
    echo "Migração de stories pulada.\n";
}
