Модуль D7 для PHP 8.2. ID vendor.module, базовый namespace Vendor\Module.
Установщик install/index.php: class vendor_module extends CModule, DoInstall/DoUninstall.
Регистрация через Bitrix\Main\ModuleManager; версия install/version.php.
SQL: install/db/mysql/install.sql и uninstall.sql. Классы в lib/orm, имена файлов строчными.
Административная страница в admin/settings.php; admin/menu.php и обёртка install/admin/.
Не создавай отдельный файл регистрации, classes/ или uninstall/index.php.
Используй общий контракт SQL и ORM. Не регистрируй установку на события пролога.
Данные выводи через main.ui.grid с проверкой прав и экранированием.
