# 🚀 Rascof-PHP-Framework

Framework PHP développé from scratch à des fins d'apprentissage — routing, container d'injection de dépendances, middleware et templating, construits brique par brique.

## 🛠️ Prérequis

- PHP >= 8.2
- Composer

## 📦 Installation

```bash
git clone https://github.com/votre-username/php-framework.git
cd php-framework
composer install
cp .env.example .env
php -S localhost:8000 -t public
```

## 🚀 Exemple rapide

```php
$router->get('/hello/{name}', function (string $name) {
    return "Hello, {$name} !";
});
```

## 📄 Licence

MIT
