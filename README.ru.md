![RosKassa для Digiseller: карты, СБП, криптовалюта](docs/banner-ru.png)

# RosKassa для Digiseller

[![CI](https://github.com/Roskassa-Finance-Money/digiseller-roskassa/actions/workflows/ci.yml/badge.svg)](https://github.com/Roskassa-Finance-Money/digiseller-roskassa/actions/workflows/ci.yml) [![Security](https://github.com/Roskassa-Finance-Money/digiseller-roskassa/actions/workflows/security.yml/badge.svg)](https://github.com/Roskassa-Finance-Money/digiseller-roskassa/actions/workflows/security.yml)

[English](README.md) · **Русский**

Модуль для продавцов Digiseller (Plati.Market, oplata.info): покупатель платит через [RosKassa](https://roskassa.net) картой, по СБП или криптовалютой, а Digiseller сам выдаёт товар.

PHP 7.4+, без базы данных и Composer. Лицензия [MIT](LICENSE).

**[Скачать последнюю версию](../../releases/latest/download/digiseller-roskassa.zip)** · [Все версии](../../releases)

## Что понадобится

- Магазин в RosKassa, прошедший модерацию.
- Любой хостинг с PHP 7.4 или новее, расширением `curl` и HTTPS.
- Аккаунт продавца Digiseller с деньгами на личном счёте: Digiseller списывает с него свою комиссию, а при нехватке средств отключает способ оплаты.

## Установка

**1. Загрузите модуль на хостинг.** [Скачайте архив](../../releases/latest/download/digiseller-roskassa.zip), распакуйте и загрузите папку `digiseller` на сайт. Вместе с файлами должны загрузиться и скрытые `.htaccess`.

**2. Создайте `config.php`.** Скопируйте `config.example.php` в `config.php` и заполните:

| Поле | Где взять |
|---|---|
| `module_url` | Адрес вашей папки: `https://ваш-сайт/digiseller` |
| `roskassa_shop_id` | RosKassa → настройки магазина → Shop ID |
| `roskassa_secret_key` | RosKassa → настройки магазина → секретный ключ |
| `roskassa_api_key` | RosKassa → настройки магазина → API-ключ |
| `digiseller_secret` | Digiseller → Продажи → Способы оплаты → API → «Секретный ключ» → «показать» |

**3. Откройте `https://ваш-сайт/digiseller/check.php`.** Страница проверит настройки и покажет два адреса для Digiseller.

**4. Вставьте адреса в Digiseller** (Продажи → Способы оплаты → API) и нажмите «сохранить»:

| Поле в Digiseller | Значение |
|---|---|
| URL оплаты | `https://ваш-сайт/digiseller/pay.php` |
| URL статуса платежа | `https://ваш-сайт/digiseller/status.php` |

**5. Настройте возврат покупателя.** В настройках магазина RosKassa укажите в полях «URL успеха» и «URL ошибки» один адрес: `https://ваш-сайт/digiseller/return.php`. Если магазин RosKassa уже работает с другим сайтом, создайте для Digiseller отдельный.

**6. Добавьте способы оплаты** на той же странице: выберите название (Карта, СБП, USDT…), отметьте валюты и нажмите «+».

**7. Купите свой самый дешёвый товар** и убедитесь, что он выдан. Затем поставьте в `config.php` `'setup_mode' => false`.

URL уведомлений в RosKassa менять не нужно: модуль передаёт его сам.

## Сразу открывать нужный способ оплаты

По умолчанию покупатель выбирает способ на странице RosKassa. Чтобы «СБП» в Digiseller сразу вела на СБП, свяжите ID способа из Digiseller (колонка «ID») с кодом RosKassa:

```php
'payment_methods' => [
    101 => 63, // СБП
    102 => 64, // Банковская карта
],
```

Частые коды: `63` СБП, `64` банковская карта, `58` USDT TRC-20, `65` USDT TON. Способ должен быть включён в вашем магазине RosKassa.

## Как это работает

```mermaid
sequenceDiagram
    participant D as Digiseller
    participant M as Модуль
    participant T as RosKassa
    D->>M: pay.php: заказ и подпись
    M->>T: Покупатель переходит на страницу оплаты
    T->>M: notify.php: оплачено
    M->>T: Проверка заказа через API
    M->>D: Статус paid
    D->>M: status.php: запрос статуса
    M->>T: Проверка заказа через API
    M->>D: paid, wait или refunded
```

Заказ считается оплаченным, только если это подтвердил API RosKassa и совпали сумма и валюта. Тестовые платежи не засчитываются.

## Если что-то не так

Причины ошибок модуль пишет в журнал ошибок PHP или в файл из `log_file`. Ключей и почты покупателей в журнале нет.

| Что видно | Что делать |
|---|---|
| `Wrong signature` при переходе к оплате | Скопируйте секретный ключ Digiseller заново, без пробелов |
| `error sign` на странице RosKassa | Проверьте `roskassa_shop_id` и `roskassa_secret_key` |
| `Wrong authorization token` в `check.php` | Проверьте `roskassa_api_key` |
| Покупатель оплатил, а товар не выдан | Выполните `php bin/resend.php НОМЕР_ЗАКАЗА` по SSH или как разовую задачу в планировщике хостинга. Команда покажет ответ Digiseller |
| `receipt` в тексте ошибки RosKassa | Отключите в магазине обязательную передачу чека: Digiseller не присылает состав заказа |
| Больше 2000 оплат за 30 дней в одном магазине RosKassa | Создайте для Digiseller отдельный магазин: иначе модуль может не найти прежнюю попытку оплаты и разрешить повторную |
| Покупатель оплатил один заказ дважды, в двух вкладках | Модуль засчитает одну оплату. Вторую верните через поддержку RosKassa |
| Запросы Digiseller не доходят | Разрешите [IP-адреса Digiseller](https://my.digiseller.com/inside/pm_api.asp) в Cloudflare или другом файрволе |
| У покупателей не открывается roskassa.net | Спросите у поддержки RosKassa рабочий адрес и укажите его в `roskassa_url` |

О возврате, сделанном в RosKassa, Digiseller узнаёт, когда сам запрашивает статус. Чтобы сообщить сразу, запустите `bin/resend.php`. Если покупатель начинал оплату несколько раз, возврат может не определиться: проверьте заказ в Digiseller и оформите возврат там.

## nginx

Файлы `.htaccess` работают только в Apache. Для nginx добавьте в блок `server` эти правила. Если папка называется иначе, замените `/digiseller/` во всех трёх местах:

```nginx
location ^~ /digiseller/ {
    location ~ ^/digiseller/(pay|status|notify|return|check)\.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php-fpm.sock; # ваш сокет PHP
    }
    location ~ ^/digiseller/ { return 404; }
}
```

## Для разработчиков

```bash
php tests/run.php
```

Вся логика в [`src/Module.php`](src/Module.php), подписи обеих систем в [`src/Signature.php`](src/Signature.php). Документация: [Digiseller](https://my.digiseller.com/inside/api_payment.asp#cpm_1), [RosKassa](https://roskassa.net/docs/). Об уязвимостях сообщайте по [SECURITY.md](SECURITY.md).
