<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).


## Tracciamento del primo ordine pagato

Il checkout pubblico registra solo il pagamento. L'admin legge i checkout già pagati
con `crm:sync-purchase-conversions`, programmato ogni minuto nello scheduler esistente.
Non serve un queue worker: anche con `QUEUE_CONNECTION=sync`, nessuna chiamata a Google
viene eseguita durante il checkout. Le vecchie chiamate `trackPurchase` registrano soltanto
un invio differito e intercettano gli errori di registrazione.

Distribuzione: eseguire le migrazioni dell'admin prima di attivare il nuovo codice.
Sul server lo scheduler dell'admin è già avviato ogni minuto dal cron:

```cron
* * * * * /opt/plesk/php/8.3/bin/php /var/www/vhosts/stuart-company.com/admin.stuart-company.com/artisan schedule:run >> /dev/null 2>&1
```

Mantenere questo cron: non serve aggiungere un processo Supervisor sul server.
I worker Supervisor esistenti continuano a gestire le code. In locale, se manca un
cron equivalente, si può avviare `php artisan schedule:work` oppure usare l'esempio
`deploy/supervisor/stuart-company-scheduler.ini.example`. Mantenere una sola istanza
dello scheduler per ambiente.
Il sito pubblico non richiede modifiche. Non eseguire il comando di sincronizzazione
in produzione per una semplice verifica: invia realmente gli eventi pendenti.

Il segnale parte solo per il primo ordine (prima scheda commerciale del lead),
con pagamento completo o acconto confermato. Il valore è `order_total_amount`,
comprensivo di IVA, e la data è `paid_at`. Saldo e ordini successivi non generano
un secondo segnale. Il registro conserva valore e data per le riprove, con un record
univoco per lead e una prenotazione atomica degli invii. Gli esiti delle piattaforme
sono indipendenti: le riprove saltano gli invii già riusciti. Dopo un errore il processo
riprova automaticamente con attese crescenti (2, 4, 8, 16, 32, 64 e 128 minuti).
Dopo otto tentativi falliti si ferma e mostra il pulsante “Riprova invio” nell'admin,
che avvia un nuovo ciclo di tentativi. Le lavorazioni interrotte sono recuperabili
automaticamente dopo 15 minuti. Data e totale originali rimangono invariati.


La migrazione mette in revisione i lead già pagati: nessun arretrato parte
automaticamente. L'anteprima è in sola lettura:

```sh
php artisan crm:sync-purchase-conversions --preview
```

Dopo aver verificato il primo ordine, autorizzare il singolo lead:

```sh
php artisan crm:sync-purchase-conversions --approve=123
```

Se il totale storico manca o coincide erroneamente con l'acconto, aggiungere
`--value` con il totale ordine verificato. Se manca la data del vecchio checkout, aggiungere `--paid-at` con la data originale
verificata. Per i vecchi link Stripe senza un checkout pagato sono obbligatori sia
`--paid-at='2026-12-01T10:30:00+01:00'` sia `--value=1200.00` (totale ordine, non acconto).
Non ricavare la data da `updated_at`: può essere stata modificata per altri motivi.
Il comando di autorizzazione non invia: prepara il lavoro per il prossimo ciclo.

GA4 oltre 72 ore è segnato come non inviabile, senza cambiare la data originale.
Google Ads richiede il GCLID; l'effettiva ammissibilità dipende dalla finestra
configurata nell'azione di conversione e dal clic. Eventuali rifiuti restano visibili
nell'admin. Il messaggio di invio indica la risposta dell'API, non garantisce
l'attribuzione nei report. Gli eventi già inviati dal codice precedente non vengono
corretti o reinviati automaticamente.

Riferimenti: [timestamp GA4](https://developers.google.com/analytics/devguides/collection/protocol/ga4/sending-events),
[conversioni Google Ads](https://developers.google.com/google-ads/api/docs/conversions/upload-offline).
