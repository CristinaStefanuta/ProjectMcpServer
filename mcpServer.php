<?php

require "vendor/autoload.php";
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

header("Content-Type: application/json");

$cerereSosita = json_decode(file_get_contents("php://input"), true);
$idRpc = isset($cerereSosita["id"]) ? $cerereSosita["id"] : null;
$metodaRpc = isset($cerereSosita["method"]) ? $cerereSosita["method"] : "";
$paramsRpc = isset($cerereSosita["params"]) ? $cerereSosita["params"] : [];

switch ($metodaRpc) {
    case "tools/list":
        $descriere = file_get_contents("tooldescription.json");
        echo json_encode([
            "jsonrpc" => "2.0",
            "id" => $idRpc,
            "result" => ["tools" => json_decode($descriere, true)]
        ]);
        break;

    case "tools/call":
        $toolDeApelat = isset($paramsRpc["name"]) ? $paramsRpc["name"] : "";
        $args = isset($paramsRpc["arguments"]) ? $paramsRpc["arguments"] : [];
        $clientHTTP = new Client();
        $rezultatFinal = " ";

        try {
            if ($toolDeApelat === "getRentalCentreRpc") {
                $nume_centru = isset($args['name']) ? $args['name'] : '';

                $sparql_query = '
                    PREFIX schema: <https://schema.org/>
                    SELECT ?address ?description ?keywords ?hours
                    WHERE {
                        ?resort a schema:SkiResort ;
                                schema:name "' . $nume_centru . '" .
                        OPTIONAL { ?resort schema:address ?address . }
                        OPTIONAL { ?resort schema:description ?description . }
                        OPTIONAL { ?resort schema:keywords ?keywords . }
                        OPTIONAL { ?resort schema:openingHours ?hours . }
                    }
                ';

                $res = $clientHTTP->request('GET', 'http://localhost:8080/rdf4j-server/repositories/grafexamen', [
                    'query' => ['query' => $sparql_query],
                    'headers' => ['Accept' => 'application/sparql-results+json']
                ]);

                $rezultatFinal = $res->getBody();
            }
            elseif ($toolDeApelat === "createRentalCentreRpc") {
                $nume_centru = isset($args['name']) ? $args['name'] : '';
                $statiune = isset($args['resort']) ? $args['resort'] : '';

                $uri_unic = 'Resort_' . time();

                $sparql_update = '
                    PREFIX ex: <http://ecoski.local/resource/>
                    PREFIX schema: <https://schema.org/>

                    INSERT DATA {
                        ex:' . $uri_unic . ' a schema:SkiResort ;
                                schema:name "' . $nume_centru . '" ;
                                schema:description "Resort: ' . $statiune . '" .
                    }
                ';

                $res = $clientHTTP->request('POST', 'http://localhost:8080/rdf4j-server/repositories/grafexamen/statements', [
                    'headers' => [
                        'Content-Type' => 'application/x-www-form-urlencoded',
                        'Accept' => 'application/json'
                    ],
                    'form_params' => [
                        'update' => $sparql_update
                    ]
                ]);

                $rezultatFinal = json_encode([
                    "status" => "success",
                    "message" => "Centrul $nume_centru din stațiunea $statiune a fost adăugat cu succes în RDF4J!"
                ]);
            }
            elseif ($toolDeApelat === "getEquipmentRest") {
                $queryString = "";
                if (isset($args['type'])) {
                    $queryString = "?type=" . $args['type'];
                } elseif (isset($args['id'])) {
                    $queryString = "?id=" . $args['id'];
                }

                $res = $clientHTTP->request('GET', 'http://localhost:4000/equipments' . $queryString);
                $rezultatFinal = $res->getBody();
            }
            elseif ($toolDeApelat === "updateEquipmentStatus") {
                $res = $clientHTTP->request('PATCH', 'http://localhost:4000/equipments/' . $args['id'], [
                    'json' => ['status' => $args['status']]
                ]);
                $rezultatFinal = $res->getBody();
            }
            elseif ($toolDeApelat === "getInstructorGraphql") {
                $query = '{"query": "{ Instructor(id: ' . $args['id'] . ') { name specialization level experienceYears } }"}';

                $res = $clientHTTP->request('POST', 'http://localhost:3000', [
                    'headers' => ['Content-Type' => 'application/json'],
                    'body' => $query
                ]);
                $rezultatFinal = $res->getBody();
            }
            elseif ($toolDeApelat === "createInstructorGraphql") {
                $name = isset($args['name']) ? $args['name'] : '';
                $spec = isset($args['specialization']) ? $args['specialization'] : '';
                $level = isset($args['level']) ? $args['level'] : '';
                $exp = isset($args['experienceYears']) ? $args['experienceYears'] : 0;

                $mutation = '{"query": "mutation { createInstructor(name: \"' . $name . '\", specialization: \"' . $spec . '\", level: \"' . $level . '\", experienceYears: ' . $exp . ') { id name level experienceYears } }"}';

                $res = $clientHTTP->request('POST', 'http://localhost:3000', [
                    'headers' => ['Content-Type' => 'application/json'],
                    'body' => $mutation
                ]);
                $rezultatFinal = $res->getBody();
            }

            echo json_encode([
                "jsonrpc" => "2.0",
                "id" => $idRpc,
                "result" => json_decode($rezultatFinal, true)
            ]);

        } catch (Exception $e) {
            echo json_encode([
                "jsonrpc" => "2.0",
                "id" => $idRpc,
                "error" => ["code" => -32603, "message" => "Eroare server date: " . $e->getMessage()]
            ]);
        } catch (GuzzleException $e) {
        }
        break;

    default:
        echo json_encode([
            "jsonrpc" => "2.0",
            "id" => $idRpc,
            "error" => ["code" => -32601, "message" => "Metoda nu a fost gasita"]
        ]);
        break;
}