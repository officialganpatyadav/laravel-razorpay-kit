# Example shop: Laravel, Blade and Tailwind CSS

```bash
composer run setup
php artisan serve
```

Open http://localhost:8000. The simulator is on, so no Razorpay account is needed. See the [guide with screenshots](../../docs/demo.md).

The parts to copy are `app/Models/Order.php`, `app/Http/Controllers/OrderController.php`, `app/Listeners/ConfirmOrder.php` and `resources/views/orders/pay.blade.php`.
