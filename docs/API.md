# API REST — Salang MLM

Base URL : `/api`

## Enveloppe de réponse

```json
{
  "success": true,
  "data": {},
  "message": null,
  "errors": null
}
```

Certaines routes conservent des champs legacy au niveau racine (ex. `stats` sur `/commissions/stats`, `balance` sur `/wallet`).

## Authentification (Sanctum)

| Méthode | Route | Auth | Description |
|---------|-------|------|-------------|
| POST | `/auth/register` | Non | Crée un compte **inactif** (pas de token) |
| POST | `/auth/login` | Non | Email + mot de passe → token Bearer si `is_active` |
| POST | `/auth/logout` | Bearer | Révoque le token courant |
| GET | `/auth/me` | Bearer | Utilisateur connecté (`UserResource`) |

Alias legacy : `POST /login`, `POST /register`, `POST /logout`.

Header : `Authorization: Bearer {token}`

## Utilisateur

| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/user` | Profil |
| PUT | `/user` | Mise à jour (champs autorisés) |
| GET | `/user/stats` | Statistiques membre (si enregistré) |

## Dashboard

| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/dashboard/stats` | KPIs (PV, équipe, wallet, rang) |
| GET | `/dashboard/chart` | 501 — non implémenté |

## Réseau

| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/network/stats` | Statistiques réseau |
| GET | `/network/tree` | Arbre généalogique |
| GET | `/network/downlines` | Descendants paginés |
| GET | `/network/search` | 501 — non implémenté |

## Wallet

| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/wallet` | Solde + `WalletResource` (+ `balance`, `pending_balance` legacy) |
| GET | `/wallet/transactions` | Historique paginé |
| POST | `/wallet/withdraw` | Délégation retrait |

## Commissions

Routes **statiques avant** `{id}` :

| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/commissions/export` | Export JSON ou `?format=csv` |
| GET | `/commissions/stats` | Agrégats (`stats` racine + `data.stats`) |
| GET | `/commissions` | Liste paginée (`data[]` + `pagination`) |
| GET | `/commissions/{id}` | Détail |

## Webhooks (web, pas `/api`)

Préfixe : `POST /webhook/{provider}` — CSRF désactivé.

| Provider | Route | Secret env | Notes |
|----------|-------|------------|-------|
| **optgateway** | `/webhook/optgateway` | `OPTGATEWAY_WEBHOOK_SECRET` | Passerelle active. Signature `OPTGateway-Signature` (`t=…,v1=…`) |
| flexpay | `/webhook/flexpay` | — | **Désactivé (410)** — migrer vers optgateway |
| crypto | `/webhook/crypto` | `CRYPTO_WEBHOOK_SECRET` | Legacy HMAC `X-Webhook-Signature` |
| mobile_money | `/webhook/mobile-money` | `MOBILE_MONEY_WEBHOOK_SECRET` | Legacy |
| payment | `/webhook/payment` | `PAYMENT_WEBHOOK_SECRET` | Legacy |

OPTGateway : HMAC-SHA256 de `timestamp.body` (fenêtre 5 min), doc https://docs.optgateway.com.  
Idempotence : `lockForUpdate` + statut terminal + cache `webhook:optgateway:{hash(event_id)}` (7 jours).  
Séparation test / prod : local = `sk_test_` + `OPTGATEWAY_ENV=sandbox` ; production = `sk_live_` + `OPTGATEWAY_ENV=live`. Un webhook sandbox (`mode=test`, `cs_test_`, `livemode=false`) reçu en production est acquitté en HTTP 200 sans crédit.

Les clés `FLEXPAY_*` ne sont plus requises pour initier un paiement.

## Codes d'erreur API

- **401** — Non authentifié / signature webhook invalide
- **403** — Compte inactif
- **422** — Validation
- **501** — Endpoint stub

En **production**, les erreurs 500 renvoient le message générique : « Une erreur est survenue » (détails réservés au dev).
