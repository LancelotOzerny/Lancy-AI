ORM D7: наследуй Bitrix\Main\ORM\Data\DataManager, методы getTableName(): string и getMap(): array.
Используй Bitrix\Main\ORM\Fields\IntegerField, StringField, TextField.
Пример ID: (new IntegerField('ID'))->configurePrimary()->configureAutocomplete().
Обязательное поле: (new StringField('NAME'))->configureRequired().
Значение по умолчанию: ->configureDefaultValue(500).
Связь: Bitrix\Main\ORM\Fields\Relations\Reference, Bitrix\Main\ORM\Query\Join.
Поля SQL и ORM должны совпадать. Не выдумывай методы и не смешивай старый API.
