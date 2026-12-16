# OxPay Crypto Payment Gateway for Joomla 4/5 & VirtueMart 4

[![Live Gateway](https://img.shields.io/badge/Live-oxwallet.app%2Foxpay-7c3aed)](https://oxwallet.app/oxpay)
[![Telegram Mini App](https://img.shields.io/badge/Telegram-@OxWalletAppBot-229ED9)](https://t.me/OxWalletAppBot/wallet)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

Native **Joomla 4/5 + VirtueMart 4** `vmpayment` plugin for accepting **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, Base, ERC-20), USDC, TON, SOL, and BTC** via [OxPay by OxWallet / OxLabs](https://oxwallet.app/oxpay).

## Features

- **Native VirtueMart `vmPSPlugin`:** Implements `plgVmConfirmedOrder`, `plgVmOnPaymentNotification`, `plgVmOnPaymentResponseReceived`, and `plgVmOnUserPaymentCancel`.
- **Non-Custodial or Custodial Mode:** Receive funds directly into your self-custodied wallet or use OxPay Merchant Vault.
- **HMAC-SHA256 Signed Webhooks:** Verifies `X-OxPay-Signature` and `X-OxPay-Timestamp` with `hash_equals()`, idempotently updates VirtueMart orders, records `oxpay_tx_hash` in `#__virtuemart_payment_plg_oxpay`, and handles `PAID`, `OVERPAID`, `PARTIALLY_PAID`, `EXPIRED`, and `FAILED`.

## Installation

1. Zip the contents of `oxpay-joomla-virtuemart` (`oxpay.xml`, `oxpay.php`, `language/`).
2. In Joomla Administrator, go to **System -> Install -> Extensions** and upload the ZIP archive.
3. Enable the plugin **VM Payment - OxPay Crypto Gateway** under **System -> Manage -> Plugins**.
4. In VirtueMart, go to **Shop -> Payment Methods -> New**, choose **VM Payment - OxPay Crypto Gateway**, save, then open the **Configuration** tab.
5. Enter your **API Key (`X-OxPay-Key`)** and **Webhook Secret** from [OxWallet Merchant Hub](https://oxwallet.app/oxpay).
6. Set your OxPay Webhook URL to:
   `https://yourstore.com/index.php?option=com_virtuemart&view=pluginresponse&task=pluginnotification&tmpl=component&pm=<PAYMENT_METHOD_ID>`

## Links

- **OxPay Merchant Hub:** https://oxwallet.app/oxpay
- **Telegram Mini App:** https://t.me/OxWalletAppBot/wallet
- **GitHub Repository:** https://github.com/Oxchanger/oxpay-joomla-virtuemart

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Founding 50 Offer (0% up to $10K, then 0.5% flat):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_joomla-virtuemart)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_joomla-virtuemart)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_joomla-virtuemart)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_joomla-virtuemart)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

MIT License — see [LICENSE](LICENSE).
