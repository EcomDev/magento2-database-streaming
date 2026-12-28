# Changelog

## 1.0.0 (2026-12-28)


### Features

* add stream query implementations with power-of-two padding ([03b5aca](https://github.com/EcomDev/magento2-database-streaming/commit/03b5aca216fffe09146a61ffb074b9c617d181e7))
* **batch:** add streaming BatchUpdater decorators, reader view, and fluent builder ([2390780](https://github.com/EcomDev/magento2-database-streaming/commit/2390780b3aa3a65ca1d454701a9bce9533be5203))
* connection management api ([fe271a7](https://github.com/EcomDev/magento2-database-streaming/commit/fe271a77466ca75729f0da0c03eb02e783852471))
* **connection:** implement scoped Magento PDO connection pool and streaming statements ([81fb7e2](https://github.com/EcomDev/magento2-database-streaming/commit/81fb7e2f42da98a8780c42e807d60017fcaf97bd))
* **cursor:** add Aggregate, AggregateQuery, and AggregateCursor components ([225d7fd](https://github.com/EcomDev/magento2-database-streaming/commit/225d7fd66878e503009ac57c86ca066f715288b6))
* INSERT ON DUPLICATE generator ([cd5fb92](https://github.com/EcomDev/magento2-database-streaming/commit/cd5fb92a989218c095e5fe90ddf9183c1efd408f))
* **progress:** add ProgressReporter interface and implementations ([2a699ec](https://github.com/EcomDev/magento2-database-streaming/commit/2a699ec6b6b5263136a8a71cc7241ab48f591354))
* **range:** add TableRangeGenerator implementation and contract ([e14af3b](https://github.com/EcomDev/magento2-database-streaming/commit/e14af3b79afb180b2202cc719a27a18a16d8828c))
* **sql:** add DeleteIn generator and argument validation for InsertOnDuplicate ([84296ec](https://github.com/EcomDev/magento2-database-streaming/commit/84296ec429dff4abfe7b2aa167a78d628324e8f9))
* **sql:** add SelectCount generator ([f58a7ab](https://github.com/EcomDev/magento2-database-streaming/commit/f58a7ab16e2a63116fe021d09ebbf5c022e87628))
* **sql:** add SelectFilter generator ([9051509](https://github.com/EcomDev/magento2-database-streaming/commit/90515097fc2e66774b5ba54fc4961d434b2f8a90))
* **sql:** add SelectIn and SelectBetween generators ([f5d2a6e](https://github.com/EcomDev/magento2-database-streaming/commit/f5d2a6ec125b3cda6d00e5c850c42ba3c1094761))
* **sql:** add SelectPrimaryKey generator ([fb0edc6](https://github.com/EcomDev/magento2-database-streaming/commit/fb0edc6958a01c65c50b11f89ad765469dc4b474))
* **sql:** add SelectRange generator ([abb08de](https://github.com/EcomDev/magento2-database-streaming/commit/abb08de3e011e4526797c411c2075f98e65814a0))
* **table:** add temporary table maintenance with LIKE, declarative schema, and auto-cleanup ([ab1a82b](https://github.com/EcomDev/magento2-database-streaming/commit/ab1a82b7a2e80fc4460ef34782e395ed5db70586))
* **testing:** add in-memory fake toolkit and assertion value objects ([8ed6f6f](https://github.com/EcomDev/magento2-database-streaming/commit/8ed6f6f7226fc34073c36349d23aee94dba46ceb))
* transaction support for connecction API ([7317fd1](https://github.com/EcomDev/magento2-database-streaming/commit/7317fd13d4f26c57467f503df1e40ff6f7d4c11b))


### Miscellaneous Chores

* add Testcontainers MySQL infrastructure and integration schemas ([ae7d334](https://github.com/EcomDev/magento2-database-streaming/commit/ae7d3349a588d66ecea59b66d01b40ea53fad71c))
* allow empty and short-missing docblocks in phpcs ([6063d1d](https://github.com/EcomDev/magento2-database-streaming/commit/6063d1d427541e735c1a7fd58c195e80aac1a663))
* configure PHPUnit coverage reporting ([5e35aba](https://github.com/EcomDev/magento2-database-streaming/commit/5e35abadedf877a146fe0b1c98dc6f9a98a98f5a))
* fix minimum php version lookup ([ca9c701](https://github.com/EcomDev/magento2-database-streaming/commit/ca9c70149f421908870189559cc2bdbbeb1850fb))
* increase PHPMD LongVariable limit to 30 ([8fd7957](https://github.com/EcomDev/magento2-database-streaming/commit/8fd79572b6438f122427eda46ded01100565314f))
* module skeleton ([d65cfc6](https://github.com/EcomDev/magento2-database-streaming/commit/d65cfc60c5d7d5c431177801db62c2006c3ae1b2))
* set composer package type to magento2-library ([5ea4397](https://github.com/EcomDev/magento2-database-streaming/commit/5ea4397051c269905ab4866486af40816ec4d43c))
* skip php version check for composer install ([4b50e2f](https://github.com/EcomDev/magento2-database-streaming/commit/4b50e2fba4a44f25af94d40251a21ba0f004e801))
* update static build ([953fd5d](https://github.com/EcomDev/magento2-database-streaming/commit/953fd5d02fd75c1bb6db0b009228c7809a5416b4))
