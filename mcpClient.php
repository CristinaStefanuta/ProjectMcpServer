<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

use GuzzleHttp\Client;

require "vendor/autoload.php";

$clientAI = new Client();
$clientMCP = new Client();
$userPrompt = isset($_GET['prompt']) ? $_GET['prompt'] : "";

$geminiKey = "PLACEHOLDER_GEMINI_KEY";
$groqKey   = "PLACEHOLDER_GROQ_KEY";

try {
    $resTools = $clientMCP->request("POST", "http://localhost/projectWebSemantic/mcpServer.php", [
        "json" => ["jsonrpc" => "2.0", "id" => 1, "method" => "tools/list"]
    ]);
    $tools = json_decode($resTools->getBody(), true)["result"]["tools"];
} catch (Exception $e) {
    die("Eroare la conectarea cu mcpServer.php. Verifică dacă calea și porturile sunt corecte.");
}

$llmPrompt = "Ești un asistent de magazin de schi. Tool-uri disponibile: " . json_encode($tools) .
    "\nUtilizatorul spune: " . $userPrompt .
    "\n\nInstrucțiune: Răspunde STRICT cu un obiect JSON care să conțină cheile 'tool' și 'parameters'. NU adăuga markdown, NU explica.";

$textRaspunsAI = "";

try {
    $geminiUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $geminiKey;
    $resAI = $clientAI->request('POST', $geminiUrl, [
        'headers' => ['Content-Type' => 'application/json'],
        'json' => [
            'contents' => [['parts' => [['text' => $llmPrompt]]]],
            'generationConfig' => ['temperature' => 0]
        ]
    ]);
    $aiResponse = json_decode($resAI->getBody(), true);
    $textRaspunsAI = $aiResponse['candidates'][0]['content']['parts'][0]['text'];

} catch (Exception $e) {
    $resAI = $clientAI->request('POST', 'https://api.groq.com/openai/v1/chat/completions', [
        'headers' => [
            'Authorization' => 'Bearer ' . $groqKey,
            'Content-Type'  => 'application/json',
        ],
        'json' => [
            'model' => 'llama-3.1-8b-instant',
            'messages' => [['role' => 'user', 'content' => $llmPrompt]],
            'temperature' => 0
        ]
    ]);
    $aiResponse = json_decode($resAI->getBody(), true);
    $textRaspunsAI = $aiResponse['choices'][0]['message']['content'];
}

$textRaspunsAI = trim($textRaspunsAI, "` \n\r\t");
if (strpos(strtolower($textRaspunsAI), 'json') === 0) {
    $textRaspunsAI = substr($textRaspunsAI, 4);
}
$decizie = json_decode($textRaspunsAI, true);

if (!$decizie || !isset($decizie['tool'])) {
    die("AI-ul nu a putut decide. Răspuns brut: " . $textRaspunsAI);
}

$numeTool = $decizie['tool'];
$parametriTool = $decizie['parameters'];

try {
    $resExec = $clientMCP->request("POST", "http://localhost/projectWebSemantic/mcpServer.php", [
        "json" => [
            "jsonrpc" => "2.0",
            "id" => 2,
            "method" => "tools/call",
            "params" => ["name" => $numeTool, "arguments" => $parametriTool]
        ]
    ]);
    $dateJson = $resExec->getBody();
} catch (Exception $e) {
    die("Eroare la execuția tool-ului pe baza de date locală.");
}

$finalPrompt = "Utilizatorul a întrebat: '$userPrompt'. Datele obținute din baza de date sunt: $dateJson. Formulează un răspuns scurt, politicos și natural în limba română.";
$raspunsFinal = "";

try {
    $resFinal = $clientAI->request('POST', $geminiUrl, [
        'headers' => ['Content-Type' => 'application/json'],
        'json' => [
            'contents' => [['parts' => [['text' => $finalPrompt]]]]
        ]
    ]);
    $raspunsFinalAI = json_decode($resFinal->getBody(), true);
    $raspunsFinal = $raspunsFinalAI['candidates'][0]['content']['parts'][0]['text'];

} catch (Exception $e) {
    $resFinal = $clientAI->request('POST', 'https://api.groq.com/openai/v1/chat/completions', [
        'headers' => [
            'Authorization' => 'Bearer ' . $groqKey,
            'Content-Type'  => 'application/json',
        ],
        'json' => [
            'model' => 'llama-3.1-8b-instant',
            'messages' => [['role' => 'user', 'content' => $finalPrompt]],
            'temperature' => 0.5
        ]
    ]);
    $raspunsFinalAI = json_decode($resFinal->getBody(), true);
    $raspunsFinal = $raspunsFinalAI['choices'][0]['message']['content'];
}

echo $raspunsFinal;