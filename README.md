# Серверная часть системы управления складом

Локальный учебный веб-прототип. Требуется PHP 8.4 с расширениями PDO и pdo_sqlite.
Например, в Debian 13 подходят пакеты php8.4-cli и php8.4-sqlite3.
Проверить интерпретатор и драйвер можно командами `php -v` и
`php -r 'print_r(PDO::getAvailableDrivers());'`. В списке драйверов должен быть sqlite.

## Запуск из каталога проекта

В Bash задайте три разных случайных пароля. Пример использует OpenSSL:

```bash
for role in ADMIN OPERATOR AUDITOR; do
  name="WAREHOUSE_${role}_PASSWORD"
  password=$(openssl rand -hex 16)
  export "$name=$password"
  printf '%s=%s\n' "$name" "$password"
done
php init.php
php -S 127.0.0.1:8080 -t public public/index.php
```

### Запуск в VS Code на Windows

Откройте в VS Code папку, в которой находится `init.php`, и выберите
«Терминал → Создать терминал». В PowerShell проверьте PHP и драйвер:

```powershell
php -v
php -m | Select-String pdo_sqlite
```

Если команда `php` не найдена, добавьте в PATH папку с `php.exe`.
Если драйвер отсутствует, выполните `php --ini`, найдите активный `php.ini`
и включите в нём `extension=pdo_sqlite`.

В том же терминале задайте три разных пароля. Каждый пароль должен
содержать не менее 16 байт. Сохраните значения для входа в браузере.

```powershell
$env:WAREHOUSE_ADMIN_PASSWORD = [guid]::NewGuid().ToString('N')
$env:WAREHOUSE_OPERATOR_PASSWORD = [guid]::NewGuid().ToString('N')
$env:WAREHOUSE_AUDITOR_PASSWORD = [guid]::NewGuid().ToString('N')

$env:WAREHOUSE_ADMIN_PASSWORD
$env:WAREHOUSE_OPERATOR_PASSWORD
$env:WAREHOUSE_AUDITOR_PASSWORD

php init.php
php -S 127.0.0.1:8080 -t public public/index.php
```

Оставьте терминал открытым и перейдите на http://127.0.0.1:8080.
Чтобы остановить сервер, нажмите Ctrl+C.

При инициализации создаётся локальная база warehouse.db. Для отдельного файла
задайте переменную WAREHOUSE_DB перед запуском init.php и сервера.
Инициализация повторно применяет схему с IF NOT EXISTS и сохраняет данные.
Корневой каталог сайта — public. SQL, исходники слоёв и база находятся вне него.

## Демонстрация

Откройте http://127.0.0.1:8080. Войдите как `admin` и добавьте товар P-01
и ячейки A-01 и B-01. В другом профиле браузера войдите как `operator`,
оформите приход 10 шт. в A-01 и перенесите 4 шт. в B-01.
В «Остатках» должны отображаться 6 и 4 шт. В «Журнале» будут две операции.
Роль `auditor` может просматривать данные.

## Проверка

Выполните `python3 verify.py` из каталога проекта. Сценарий использует Python 3
со стандартной библиотекой, запускает собственные PHP-процессы и временную БД.
Два независимых процесса обращаются к одной БД в тесте конкурентного расхода.
Если PHP отсутствует в PATH, укажите путь к нему в переменной WAREHOUSE_PHP.
