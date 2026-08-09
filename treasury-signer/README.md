# Private TRX Treasury Signer

Bind this service to `127.0.0.1` or a firewall-restricted private interface only. It uses TronWeb for TRON address handling, transaction construction, signing, and broadcast. The private key must exist only in this directory's protected `.env` or an injected secret.

```powershell
cd treasury-signer
npm install
Copy-Item .env.example .env
npm run wallet:generate
npm start
```

Copy only the displayed public address to Laravel's `TREASURY_TRON_ADDRESS`. Set the same random HMAC secret and key ID on both services. Never commit either `.env` file.
