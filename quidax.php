<?php

$url = 'https://openapi.quidax.io/exchange-open-api/api/v1/fee?currency=usdt&network=erc20';

$curl = curl_init();

curl_setopt_array($curl, [
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPGET => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer wd16oBgpHS7v91xh8WiE19LN2v2KdwmH',
        'Accept: application/json',
    ],
]);

$response = curl_exec($curl);
$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

if (curl_errno($curl)) {
    echo 'cURL Error: ' . curl_error($curl);
} else {
    echo "HTTP Status: {$httpCode}\n";

    $data = json_decode($response, true);

    echo json_encode($data, JSON_PRETTY_PRINT);
}

curl_close($curl);
