# Laravel BRI API Package

Laravel package for integrating with BRI API (Bank Rakyat Indonesia)

## BRIVA (Virtual Account) quick start

```php path=null start=null
use LaravelBriApi\BrivaClient;

$briva = new BrivaClient(
    clientId: 'CONSUMER_KEY',
    clientSecret: 'CONSUMER_SECRET',
    sandbox: true
);

// Create VA
$briva->create([
    'institutionCode' => 'J104408',
    'brivaNo' => '77777',
    'custCode' => '1234567890',
    'nama' => 'John Doe',
    'amount' => '10000',
    'keterangan' => 'Test VA',
    'expiredDate' => '20260201120000', // yyyyMMddHHmmss
]);

// Fetch VA detail
$briva->get('J104408', '77777', '1234567890');

// Verify BRIVA push notification
$isValid = $briva->verifyNotificationSignature(
    $receivedSignature,
    $fullRequestUrl,
    $_SERVER['REQUEST_METHOD'],
    $_SERVER['HTTP_AUTHORIZATION'],
    $_SERVER['HTTP_BRI_TIMESTAMP'],
    $rawBody
);
```

## Account Information (Balance Inquiry)

```php path=null start=null
use LaravelBriApi\AccountInfoClient;

$ai = new AccountInfoClient('CONSUMER_KEY', 'CONSUMER_SECRET', sandbox: true);
$info = $ai->get('020601000255504'); // returns balance and related metadata
```

## Fund Transfer (Internal & External)

```php path=null start=null
use LaravelBriApi\FundTransferClient;

$ft = new FundTransferClient('CONSUMER_KEY', 'CONSUMER_SECRET', sandbox: true);

// Internal account validation
$ft->validateInternalAccount('020601000255504', '0206010060313061');

// Internal transfer
$ft->transferInternal([
    'noReferral' => '20210202126111111111',
    'sourceAccount' => '020601000255504',
    'beneficiaryAccount' => '0206010060313061',
    'amount' => '10000.00',
    'feeType' => 'OUR',
    'transactionDateTime' => '09-03-2021 15:08:00',
    'remark' => 'REMARK TEST',
]);

// External account validation
$ft->validateExternalAccount('014', '1234567890');

// External transfer
$ft->transferExternal([
    'noReferral' => '20210202126111111112',
    'sourceAccount' => '020601000255504',
    'beneficiaryAccount' => '1234567890',
    'beneficiaryBankCode' => '014',
    'amount' => '10000.00',
    'feeType' => 'OUR',
    'transactionDateTime' => '09-03-2021 15:10:00',
    'remark' => 'REMARK TEST EXTERNAL',
]);
```
