# Security

## English

Report vulnerabilities privately: **Security → Report a vulnerability**. Do not use public issues and never post `config.php`, keys or full logs. Fixes are released for the latest version.

How the module protects payments:

- every Digiseller request and every RosKassa notification must carry a valid signature;
- `paid` is sent to Digiseller only after the RosKassa API confirms the order, amount and currency;
- test payments never count as paid;
- if RosKassa cannot be reached, the module answers with an error and never guesses.

Semgrep, PHPStan and Gitleaks check the code on every change and once a week.

## Русский

Об уязвимости сообщите закрыто: вкладка **Security → Report a vulnerability**. Не пишите о ней в Issues и не публикуйте `config.php`, ключи и полные журналы. Исправления выходят для последней версии.

Как модуль защищает платежи:

- каждый запрос Digiseller и каждое уведомление RosKassa проверяются по подписи;
- статус `paid` уходит в Digiseller, только когда API RosKassa подтвердил заказ, сумму и валюту;
- тестовые платежи не засчитываются;
- если RosKassa недоступна, модуль отвечает ошибкой, а не догадкой.

Код проверяют Semgrep, PHPStan и Gitleaks при каждом изменении и раз в неделю.
