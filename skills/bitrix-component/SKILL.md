Компонент D7: .description.php, .parameters.php при необходимости, class.php (CBitrixComponent).
В executeComponent() подготовь данные и вызови includeComponentTemplate().
В шаблоне templates/.default/ используй template.php, style.css и script.js отдельно.
Проверяй B_PROLOG_INCLUDED, валидируй параметры, экранируй вывод, используй кеш с учётом параметров и прав.
Не создавай маршруты и контроллеры без необходимости.
