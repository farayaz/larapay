<h1 align="center">Larapay | لاراپِی</h1>
<p align="center">
    <a href="https://github.com/farayaz/larapay"><img src="https://img.shields.io/github/stars/farayaz/larapay" alt="GitHub Repo stars"></a>
    <a href="https://packagist.org/packages/farayaz/larapay"><img src="https://img.shields.io/packagist/dt/farayaz/larapay" alt="Total Downloads"></a>
    <a href="https://packagist.org/packages/farayaz/larapay"><img src="https://img.shields.io/packagist/v/farayaz/larapay" alt="Latest Stable Version"></a>
    <a href="https://packagist.org/packages/farayaz/larapay"><img src="https://img.shields.io/packagist/l/farayaz/larapay" alt="License"></a>
    <a href="https://packagist.org/packages/farayaz/larapay"><img src="https://img.shields.io/packagist/php-v/farayaz/larapay" alt="PHP Version"></a>
</p>

Larapay is a Laravel package for integrating Iranian payment gateways.

لاراپی یک پکیج لاراول برای اتصال به درگاه‌های پرداختی ایرانی است.

---

## Requirements | نیازمندی‌ها

- **PHP**: `^8.2`
- **Laravel**: `^12.0` | `^13.0`

---

## Installation | نصب

```bash
composer require farayaz/larapay:3.x-dev
```

---

## Configuration | تنظیمات

No configuration file is required. Just pass the gateway config directly when calling the gateway.

نیازی به فایل کانفیگ جداگانه نیست. تنظیمات درگاه را مستقیماً هنگام فراخوانی ارسال کنید.

Each gateway has its own required parameters. See the [Gateways table](#gateways--درگاه‌ها) below.

هر درگاه پارامترهای مورد نیاز خود را دارد. به جدول درگاه‌ها مراجعه کنید.

---

## Gateways | درگاه‌ها

| Class                | Name (en)                                      | Name (fa)                    | Requirements                                                                           | Features                     |
| -------------------- | ---------------------------------------------- | ---------------------------- | -------------------------------------------------------------------------------------- | ---------------------------- |
| **AsanPardakht**     | [AsanPardakht](https://asanpardakht.ir)        | آسان پرداخت (آپ)             | `username`, `password`, `merchant_configuration_id`                                    | -                            |
| **Azkivam**          | [Azkivam](https://azkivam.com/)                | ازکی وام                     | `merchant_id`, `api_key`                                                               | -                            |
| **BehPardakht**      | [Beh Pardakht Mellat](https://behpardakht.com) | به‌پرداخت ملت                | `terminal_id`, `username`, `password`, `is_credit`                                     | -                            |
| **Bitpay**           | [Bitpay](https://bitpay.ir/)                   | بیت پی                       | `api`, `sandbox`                                                                       | -                            |
| **Digipay**          | [Digipay](https://www.mydigipay.com)           | دیجی‌پی                      | `username`, `password`, `client_id`, `client_secret`                                   | -                            |
| **ECD**              | [Electronic Card Damavand](https://ecd-co.ir)  | پرداخت الکترونیک دماوند      | `terminal_number`, `hash_key`                                                          | -                            |
| **FanavaCard**       | [FanavaCard](https://fanavacard.ir)            | فن‌آوا کارت                  | `user_id`, `password`                                                                  | -                            |
| **IdPay**            | [IdPay](https://idpay.ir)                      | آیدی‌پی                      | `apiKey`, `sandbox`                                                                    | -                            |
| **IranDargah**       | [IranDargah](https://irandargah.com)           | ایران درگاه                  | `merchant_id`, `sandbox`                                                               | -                            |
| **IranKish**         | [Iran Kish](https://www.irankish.com)          | ایران کیش                    | `terminalId`, `password`, `acceptorId`, `pubKey`                                       | -                            |
| **IsipaymentSamin**  | [Isipayment Samin](https://isipayment.ir)      | ایزایران ثمین                | `merchant_code`, `merchant_password`, `terminal_code`, `type`, `number_of_installment` | -                            |
| **JetPay**           | [JetPay](https://mybajet.ir/)                  | جت‌پی                        | `username`, `password`, `terminal_id`, `credit_id`                                     | Bulk Check, Transaction List, Refund, Inquiry |
| **Keepa**            | [Keepa - Kipaa](https://keepa.ir)              | کیپا                         | `token`                                                                                | -                            |
| **MehrIran**         | [MehrIran](https://qmb.ir)                     | بانک مهر ایران               | `terminal_id`, `merchant_nid`, `encrypt_key`                                           | -                            |
| **NextPay**          | [NextPay](https://nextpay.org)                 | نکست پی                      | `api_key`                                                                              | -                            |
| **Omidpay**          | [Omidpay - Sayan Card](https://omidpayment.ir) | امید پی (سایان کارت)         | `user_id`, `password`                                                                  | -                            |
| **PardakhtNovin**    | [Pardakht Novin](https://pna.co.ir)            | پرداخت نوین                  | `userId`, `password`, `terminalId`                                                     | -                            |
| **PayPing**          | [PayPing](https://payping.ir)                  | پی پینگ                      | `token`                                                                                | -                            |
| **PEC**              | [PEC](https://pec.ir)                          | تجارت الکترونیک پارسیان      | `login_account`                                                                        | -                            |
| **PEP**              | [PEP](https://pep.co.ir)                       | پرداخت الکترونیک پاسارگاد    | `username`, `password`, `terminal_number`                                              | -                            |
| **Polam**            | [Polam (Poolam)](https://polam.io)             | پولام                        | `api_key`                                                                              | -                            |
| **RefahBeta**        | [Refah Beta](https://beta.refah-bank.ir)       | بانک رفاه بتا                | `client_id`, `client_secret`, `api_key`, `number_of_installments`                      | Bulk Check                   |
| **Sadad**            | [Sadad](https://sadadpsp.ir)                   | پرداخت الکترونیک سداد (ملی)  | `terminal_id`, `merchant_id`, `key`                                                    | -                            |
| **SadadBNPL**        | [SadadBNPL](https://sadadpsp.ir)               | سداد BNPL                    | `terminal_id`, `merchant_id`, `key`                                                    | -                            |
| **Sep**              | [Saman Electronic Payment](https://www.sep.ir) | پرداخت الکترونیک سامان (سپ)  | `terminalId`                                                                           | -                            |
| **SalamPay** | [SalamPay](https://docs.salam-pay.com/) | سلام‌پی | `client_secret` | Order, `seller_user_id`, `configs` |
| **Sepal**            | [Sepal](https://sepal.ir)                      | سپال                         | `api_key`                                                                              | -                            |
| **SepehrPay**        | [Sepehr Pay](https://www.sepehrpay.com)        | پرداخت الکترونیک سپهر (مبنا) | `terminalId`                                                                           | -                            |
| **Shepa**            | [Shepa](https://shepa.com)                     | شپا                          | `api`                                                                                  | -                            |
| **SnappPay**         | [SnappPay](https://snapppay.ir)                | اسنپ‌پی                      | `username`, `password`, `client_id`, `client_secret`                                   | Order, Eligibility, Settle, Revert, Inquiry, Cancel, Update |
| **TabaPay**          | [TabaPay](https://tabapay.ir)                  | تاباپی                       | `token`                                                                                | -                            |
| **TejaratBajet**     | [Tejarat Bajet](https://mybajet.ir)            | بانک تجارت - باجت            | `client_id`, `client_secret`, `sandbox`                                                | Bulk Check                   |
| :test_tube: **Test** | **Test**                                       | **تست**                      | -                                                                                      | Order, Cancel, Refund, Update |
| **Vandar**           | [Vandar](https://vandar.io)                    | وندار                        | `api_key`                                                                              | -                            |
| **Vibe**             | [Vibe](https://vibe.ir)                        | وایب                         | `api_key`                                                                              | Order |
| **VibeCustom**       | [Vibe Custom](https://vibe.ir)                 | وایب سفارشی                  | `api_key`                                                                              | Order |
| **ZarinPal**         | [Zarin Pal](https://www.zarinpal.com)          | زرین پال                     | `merchant_id`                                                                          | -                            |
| **Zibal**            | [Zibal](https://zibal.ir)                      | زیبال                        | `merchant`                                                                             | -                            |

## Larapay 3 | مهاجرت از نسخه ۲

نسخه ۳ با PHP 8.2 به بالا و Laravel 12 یا 13 کار می‌کند. درگاه‌های SOAP به افزونه `ext-soap` نیاز دارند. برای توسعه محلی، پکیج را به صورت مخزن Composer از نوع `path` با نسخه `3.x-dev` نصب کنید. پس از انتشار نسخه پایدار از قید `^3.0` استفاده کنید.

| نسخه ۲ | نسخه ۳ |
|---|---|
| `gateway()` روی همان نمونه | هر بار یک `PaymentGateway` مستقل |
| `request($id, $amount, ...)` | `request(new PaymentRequest(...))` |
| `$result['token']` و `$result['fee']` | `$result->token` و `$result->fee` |
| `redirect($id, $token, $callbackUrl)` | `$result->redirect()` یا در درخواست بعد، `redirect($id, $token, $callbackUrl, $paymentUrl)` |
| `verify($id, $amount, ...)` | `verify(new VerifyRequest(...))` |
| `reference_id` و `tracking_code` | `referenceId` و `trackingCode` |
| `refund($id, ...)` | `refund($payment, $amount, $operationId, $otp)` |
| `listTransactions()` و `bulkCheck()` | هر دو حفظ شده‌اند. `transactions()` هم در دسترس است |
| `Gateways\JetPay` | `Gateways\JetPay\JetPay` و به همین ترتیب برای سایر درایورها |

پکیج جدول یا مدل اجباری ندارد. اپلیکیشن باید پیش از تغییر نسخه، نوع بازگشتی سرویس‌های خود، خواندن فیلدهای نتیجه، قرارداد درگاه‌های سفارشی و نحوه ذخیره شناسه‌ها را به‌روز کند. برای پرداخت‌های قدیمی فاقد تصویر سبد، لغو ردیفی را غیرفعال نگه دارید.

### Checkout | پرداخت و تأیید

```php
use Farayaz\Larapay\LarapayFacade as Larapay;
use Farayaz\Larapay\Data\{Category, Customer, Order, OrderItem, PaymentRequest};
use Farayaz\Larapay\Data\{Payment, TransactionIdentity, VerifyRequest, CancelItem};
use Farayaz\Larapay\Enums\{Capability, OperationStatus};

$gateway = Larapay::gateway('SnappPay', $config);
$customer = new Customer(mobile: $mobile, nationalId: $nationalId);
$category = new Category(7, 'پوشاک');
$order = new Order(1001, [
    new OrderItem(101, 'کفش', 1_000_000, 3, $category),
    new OrderItem(102, 'کیف', 500_000, 2, $category),
]);

$result = $gateway->request(new PaymentRequest(
    id: $paymentId,
    amount: $order->amount,
    callbackUrl: $callbackUrl,
    customer: $customer,
    order: $order,
));

// Persist the local ID, gateway, merchant, amount, order, customer,
// token and paymentUrl before leaving the checkout request.
return $result->redirect();
```

برای پرداخت ساده، مثلاً زرین‌پال، از `new PaymentRequest($paymentId, $amount, $callbackUrl)` استفاده کنید. درگاه‌هایی که مشخصات مشتری می‌خواهند باید `Customer` را هم دریافت کنند. فقط درگاه‌های دارای `Capability::OrderPayment` ردیف‌ها را در درخواست خارجی نگاشت می‌کنند. در جت‌پی سبد برای محاسبه مرجوعی در اپلیکیشن نگهداری می‌شود.

در درخواست بعدی، اطلاعات را از رکورد ذخیره‌شده بازیابی کنید. خود `PaymentResult` شامل تابع هدایت است و نباید در session یا queue سریال شود. مقدار `nextAction` نوع مرحله بعد را نشان می‌دهد.

```php
$gateway = Larapay::gateway($gatewayName, $merchantConfig);
$identity = new TransactionIdentity(id: $paymentId, token: $storedToken);
$receipt = $gateway->verify(new VerifyRequest(
    transaction: $identity,
    amount: $storedAmount,
    params: $validatedCallback,
    customer: $storedCustomer,
));

$payment = new Payment(
    transaction: new TransactionIdentity($paymentId, $storedToken, $receipt->referenceId),
    amount: $storedAmount,
    order: $storedOrder,
    status: $receipt->status,
    customer: $storedCustomer,
);
```

اطلاعات مالی و توکن را از پارامترهای بازگشتی مرورگر نخوانید. قبل از تأیید، رکورد را به‌صورت اتمیک از وضعیت انتظار خارج کنید تا callback تکراری دوباره پردازش نشود.

### Orders | سبد و مبلغ

تمام مبالغ عدد صحیح به ریال و قیمت ردیف، قیمت یک واحد است. شناسه ردیف باید در کل سفارش یکتا باشد. دو ردیف با `productId` یکسان مجازند. برای چند سبد از `new Order(id: 1, carts: [new Cart(id: 7, items: $items, shipping: 10000, tax: 5000)])` و کلاس `Farayaz\Larapay\Data\Cart` استفاده کنید.

مجموع هر سبد برابر جمع قیمت ضرب در تعداد و هزینه ارسال و مالیاتی است که در قیمت لحاظ نشده‌اند. برای هزینه‌های لحاظ‌شده از `isShipmentIncluded` و `isTaxIncluded` استفاده کنید. مبلغ پرداخت برابر جمع سبدها منهای `discount` و `externalSourceAmount` است.

### Returns | لغو، کاهش سفارش و استرداد

نمونه‌های زیر مستقل هستند. برای هر عملیات یک شناسه یکتا بسازید و آخرین مانده تأییدشده را به پکیج بدهید.

```php
// Full cancellation
$result = $gateway->cancel($payment, operationId: 'return-1');

// One unit of line 101 and all remaining units of line 102
$result = $gateway->cancelItems($payment, [
    new CancelItem(101, quantity: 1),
    new CancelItem(102),
], operationId: 'return-2');

// Merchant recalculates discounts, shipping and taxes
$result = $gateway->updateOrder($payment, $recalculatedOrder, 'return-3');

// Amount-only refunds, where supported
if ($gateway->supports(Capability::PartialRefund)) {
    $result = $gateway->refund($payment, 500_000, 'return-4', otp: $otp);
}
```

- حذف آخرین ردیف به لغو کل مانده تبدیل می‌شود. در سفارش دارای تخفیف، ارسال، مالیات یا منبع پرداخت دیگر، برای اصلاح جزئی از `updateOrder` استفاده کنید. فروشگاه باید مبلغ جدید را طبق قواعد خود محاسبه کند.
- فقط در وضعیت `OperationStatus::Succeeded` مقدار `$result->payment` را جایگزین تصویر قبلی کنید. `$result->amount` مبلغ برگشتی است. بعد از استرداد مبلغ آزاد، تصویر ردیف‌ها دیگر قابل استنتاج نیست و مقدار `order` تهی می‌شود.
- ذخیره یکتای `operationId`، کنترل نسخه و جلوگیری از عملیات هم‌زمان در اختیار اپلیکیشن است. قبل از تماس با درگاه، درخواست را ثبت و مانده را رزرو کنید. شناسه محلی تضمین حذف درخواست تکراری در سرویس خارجی نیست.
- پاسخ مبهم یا قطع اتصال می‌تواند `OperationStatus::Unknown` یا `UnknownOutcomeException` ایجاد کند. مانده را تغییر ندهید. ابتدا `$gateway->inquiry($payment->transaction)` را با سوابق تطبیق دهید. در صورت ابهام، بررسی دستی لازم است. تکرار خودکار عملیات مالی مجاز نیست.
- خطاهای درگاه و قابلیت پشتیبانی‌نشده از خانواده `LarapayException` هستند. خطاهای اعتبارسنجی سبد از نوع `InvalidOrderException` هستند.

### SnappPay

- پیش از نمایش روش پرداخت، `$gateway->eligibility($amount)` را بررسی کنید و `title` و `description` برگشتی را نمایش دهید. ارسال درخواست پرداخت نیز صلاحیت را بررسی می‌کند. `forcedPaymentMethodTypes` را فقط در صورت فعال بودن برای پذیرنده تنظیم کنید.
- برای محیط آزمایشی، `sandbox => true` را در تنظیمات درگاه بگذارید تا API از `https://api.snapppay.dev` استفاده کند. در حالت پیش‌فرض، API از `https://api.snapppay.ir` استفاده می‌کند. مقدار صریح `base_url` بر هر دو حالت اولویت دارد.
- ارسال سبد، موبایل و نام دسته‌بندی لازم است. مقدار پیش‌فرض `commissionType` برابر ۱۰۰ است. آدرس پرداخت از `paymentPageUrl` درگاه دریافت می‌شود.
- callback از نوع POST شامل `transactionId`، `amount` و `state` است. در حالت معمول پس از verify عملیات settle انجام می‌شود. برای کنترل دستی از `autoSettle: false` در `VerifyRequest` و سپس `settle($identity)` یا `revert($verifiedPayment, $operationId)` استفاده کنید.
- پس از تسویه، لغو کامل به `cancel` و کاهش مبلغ به `update` با کل سبد باقی‌مانده نگاشت می‌شود. پیش از هر دو عملیات از مسئول مجاز تأیید بگیرید. استرداد مبلغ آزاد پشتیبانی نمی‌شود.

### JetPay

در صورت نیاز به رمز، ابتدا `$gateway->sendRefundOtp($payment)` را اجرا کنید. در درخواست بعدی رمز را به `refund`، `cancel` یا `cancelItems` بدهید. کد ملی و شماره مرجع خرید الزامی‌اند. رمز را ذخیره نکنید.

```php
if (in_array($refund->status, [OperationStatus::Pending, OperationStatus::RequiresConfirmation], true)) {
    $refund = $gateway->confirmRefund($payment, $refund);
}
```

در هر نوبت آخرین نتیجه را با شناسه استرداد، `sourceReferenceId`، `proposedOrder` و `confirmationSent` حفظ کنید. این متد ابتدا استعلام می‌کند، فقط پس از `REFUNDED` تأیید را ارسال می‌کند و تنها پس از مشاهده `REFUND_CONFIRM / CONFIRMED` مانده جدید را برمی‌گرداند. اگر سوابق چند مرجوعی قابل تفکیک نباشند، نتیجه نامشخص است. در `bulkCheck` وضعیت استرداد به callback پرداخت ناموفق ارسال نمی‌شود. گزارش تراکنش‌ها با `transactions(new TransactionQuery(...))` و `supportedTransactionFilters()` در دسترس است.

### Custom gateways | درگاه اختصاصی

برای ساخت درایور و تست اولیه در پروژه مصرف‌کننده از `php artisan larapay:make-gateway MyProvider` استفاده کنید. تنظیمات پذیرنده در آرایه `$config` سازنده قرار می‌گیرند.

هر درایور قرارداد `Interfaces\Gateway` و قراردادهای مرتبط، مانند `CreatesPayments` و `VerifiesPayments` را پیاده می‌کند. ارث‌بری از `GatewayAbstract` اختیاری است. در Service Provider اپلیکیشن، `Larapay::extend('MyGateway', MyGateway::class)` را ثبت کنید. نام درگاه را از تنظیمات معتبر اپلیکیشن بخوانید.

### Tests

```bash
composer install
composer test
```

آزمون‌ها از Testbench و پاسخ‌های شبیه‌سازی‌شده استفاده می‌کنند. برای اتصال واقعی هر پذیرنده، نهایی‌سازی و استرداد را در محیط آزمایشی همان درگاه نیز بررسی کنید.

## License | مجوز

[MIT](LICENSE)
