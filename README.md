![RosKassa for Digiseller: cards, SBP, crypto](docs/banner-en.png)

# RosKassa for Digiseller

[![CI](https://github.com/Roskassa-Finance-Money/digiseller-roskassa/actions/workflows/ci.yml/badge.svg)](https://github.com/Roskassa-Finance-Money/digiseller-roskassa/actions/workflows/ci.yml) [![Security](https://github.com/Roskassa-Finance-Money/digiseller-roskassa/actions/workflows/security.yml/badge.svg)](https://github.com/Roskassa-Finance-Money/digiseller-roskassa/actions/workflows/security.yml)

**English** · [Русский](README.ru.md)

A module for Digiseller sellers (Plati.Market, oplata.info): buyers pay through [RosKassa](https://roskassa.net) by card, SBP or crypto, and Digiseller delivers the goods automatically.

PHP 7.4+, no database, no Composer. [MIT](LICENSE) license.

**[Download the latest version](../../releases/latest/download/digiseller-roskassa.zip)** · [All versions](../../releases)

## Requirements

- An approved RosKassa shop.
- Any hosting with PHP 7.4 or newer, the `curl` extension and HTTPS.
- A Digiseller seller account with a positive personal balance: Digiseller takes its fee from it and disables the payment method when the money runs out.

## Setup

1. **Upload the module.** [Download the archive](../../releases/latest/download/digiseller-roskassa.zip), unpack it and upload the `digiseller` folder to your site. Include the hidden `.htaccess` files.
2. **Create `config.php`** from `config.example.php`:

   | Field | Where to find it |
   |---|---|
   | `module_url` | Your folder address: `https://your-site/digiseller` |
   | `roskassa_shop_id`, `roskassa_secret_key`, `roskassa_api_key` | RosKassa → shop settings |
   | `digiseller_secret` | Digiseller → Sales → Payment methods → API → secret key |

3. **Open `https://your-site/digiseller/check.php`.** It checks the settings and shows the two addresses for Digiseller.
4. **Save them in Digiseller** (Payment methods → API). Payment URL: `https://your-site/digiseller/pay.php`. Payment status URL: `https://your-site/digiseller/status.php`.
5. **Set the return address.** In the RosKassa shop settings put `https://your-site/digiseller/return.php` in both the success URL and the fail URL. If that shop already serves another site, create a separate one for Digiseller.
6. **Add payment methods** on the same page: choose a name, tick the currencies, press "+".
7. **Buy your cheapest product** and make sure it is delivered. Then set `'setup_mode' => false` in `config.php`.

Leave the notification URL in RosKassa as it is: the module passes its own.

## Opening a specific payment method

By default the buyer chooses a method on the RosKassa page. To skip that step, map the Digiseller method ID (the "ID" column) to a RosKassa code in `payment_methods`. Common codes: `63` SBP, `64` bank card, `58` USDT TRC-20, `65` USDT TON. The method must be enabled in your shop.

## How it works

`pay.php` checks the Digiseller signature and sends the buyer to RosKassa. `notify.php` receives the payment notification, confirms the order through the RosKassa API and reports `paid` to Digiseller. `status.php` answers when Digiseller asks for the status itself.

An order is paid only when the RosKassa API confirms it with the same amount and currency. Test payments never count.

## Troubleshooting

Errors go to the PHP error log or to `log_file`, without keys or buyer emails.

| Problem | Fix |
|---|---|
| `Wrong signature` when going to payment | Copy the Digiseller secret key again, without spaces |
| `error sign` on the RosKassa page | Check `roskassa_shop_id` and `roskassa_secret_key` |
| `Wrong authorization token` in `check.php` | Check `roskassa_api_key` |
| Paid, but the goods were not delivered | Run `php bin/resend.php INVOICE_ID` over SSH or as a one-off task in your hosting scheduler. It prints the answer from Digiseller |
| RosKassa error mentions `receipt` | Turn off mandatory receipts in the shop: Digiseller does not send order contents |
| More than 2000 payments in 30 days in one RosKassa shop | Create a separate shop for Digiseller: otherwise the module may miss an earlier payment attempt and allow a second one |
| The buyer paid for one order twice, in two tabs | The module counts one payment. Refund the other through RosKassa support |
| Digiseller requests do not arrive | Allow the [Digiseller IP addresses](https://my.digiseller.com/inside/pm_api.asp) in Cloudflare or your firewall |
| Buyers cannot open roskassa.net | Ask RosKassa support for a working address and set it in `roskassa_url` |

Digiseller learns about a refund made in RosKassa when it next asks for the status. To report it immediately, run `bin/resend.php`. If the buyer started the payment several times, the refund may go undetected: check the order in Digiseller and refund it there.

On nginx the `.htaccess` files have no effect: use the [nginx rules](README.md#nginx) from the Russian README and replace `/digiseller/` with your folder in all three places.

## Development

Run `php tests/run.php`. Protocol references: [Digiseller](https://my.digiseller.com/inside/api_payment.asp#cpm_1), [RosKassa](https://roskassa.net/docs/). Report vulnerabilities as described in [SECURITY.md](SECURITY.md).
