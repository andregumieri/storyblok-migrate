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

    echo "Criando componente: " . $comp['name'] . "\n";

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
}

echo "Transferência de componentes concluída.\n";
