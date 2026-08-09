<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class TronSignerClient
{
    public function health(): array { return $this->request('GET', '/health'); }
    public function balance(): array { return $this->request('GET', '/balance'); }
    public function payout(string $key, string $to, int $amountSun): array { return $this->request('POST', '/payout', ['idempotencyKey'=>$key,'treasuryAddress'=>config('treasury.address'),'to'=>$to,'amountSun'=>(string)$amountSun]); }
    public function query(?string $txid, string $key): array { return $this->request('POST', '/query', ['txid'=>$txid,'idempotencyKey'=>$key]); }

    private function request(string $method, string $path, array $body=[]): array
    {
        $secret=(string)config('treasury.signer_secret');
        if ($secret==='') throw new RuntimeException('Treasury signer authentication is not configured.');
        $timestamp=(string)time(); $nonce=(string)Str::uuid();
        $json=$body ? json_encode($body, JSON_UNESCAPED_SLASHES) : '';
        $hash=hash('sha256',$json); $canonical="$timestamp\n$nonce\n$method\n$path\n$hash";
        $response=Http::timeout(config('treasury.timeout'))->withHeaders([
            'X-Signer-Key'=>config('treasury.signer_key_id'),'X-Signer-Timestamp'=>$timestamp,
            'X-Signer-Nonce'=>$nonce,'X-Signer-Signature'=>hash_hmac('sha256',$canonical,$secret),
        ])->withBody($json,'application/json')->send($method,config('treasury.signer_url').$path);
        if (!$response->successful()) {
            $remoteError = (string) ($response->json('error') ?? 'request_failed');
            $remoteError = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $remoteError) ?: 'request_failed';
            throw new RuntimeException('Treasury signer '.$remoteError.' (HTTP '.$response->status().').');
        }
        return $response->json() ?? throw new RuntimeException('Treasury signer returned an invalid response.');
    }
}
