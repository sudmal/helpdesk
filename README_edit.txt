PHP файлы (app/, routes/, config/, database/ и т.д.)

Сохранил файл → сразу работает на тесте (Z:\ это прямой маунт). Затем:


php artisan cache:clear        # если трогал настройки/роуты
git add -u
git commit -m "..."
git push origin master
На проде:


git pull
/usr/local/bin/php8.2 artisan cache:clear
Vue / CSS / JS файлы (resources/js/, resources/css/)

После сохранения нужна сборка — браузер видит только public/build/:


npm run build
git add -f public/build/
git add -u
git commit -m "..."
git push origin master
На проде:


git pull
(Node.js на проде нет — сборка только на тесте, public/build/ коммитится в git)

Миграции (database/migrations/)


php artisan migrate
git add -u
git commit -m "..."
git push origin master
На проде:


git pull
/usr/local/bin/php8.2 artisan migrate
Правило: если правишь только PHP — npm run build не нужен. Если правишь Vue/CSS — без сборки изменения не появятся в браузере.
#################################################
1. Найти нужный файл и строку. Раз вы знаете текст на экране — просто ищем его в коде:


grep -rn "эвристика по фактическим звонкам" resources/js
→ находит resources/js/Pages/Reports/Index.vue, строка 257.

2. Скопировать файл в рабочую (временную) папку, где его можно свободно редактировать:


copy Z:\resources\js\Pages\Reports\Index.vue C:\путь\к\scratchpad\Index.vue
3. Открыть и отредактировать эту копию — убрать нужный кусок текста.

4. Закинуть на сервер во временную папку:


scp Index.vue das@193.233.140.36:/tmp/Index.vue
5. Убрать переносы строк Windows (CRLF) — иначе сайт может упасть с 500-й ошибкой:


ssh das@193.233.140.36 "sed -i 's/\r//' /tmp/Index.vue"
6. Положить файл на настоящее место и выставить владельца/права как у остальных файлов сайта (www-data, 644):


ssh das@193.233.140.36 "
sudo cp /tmp/Index.vue /var/www/sites/vega8helpdesk/resources/js/Pages/Reports/Index.vue
sudo chown www-data:www-data /var/www/sites/vega8helpdesk/resources/js/Pages/Reports/Index.vue
sudo chmod 644 /var/www/sites/vega8helpdesk/resources/js/Pages/Reports/Index.vue
rm -f /tmp/Index.vue
"
7. Пересобрать фронтенд — Vue-файлы не работают «как есть», их нужно скомпилировать в JS, который реально грузит браузер:


ssh das@193.233.140.36 "cd /var/www/sites/vega8helpdesk && sudo -u www-data npm run build"
8. Закоммитить в git (но не пушить без явной просьбы — так у вас заведено):


ssh das@193.233.140.36 "cd /var/www/sites/vega8helpdesk && sudo -u www-data git add resources/js/Pages/Reports/Index.vue public/build && sudo -u www-data git commit -m 'убрать пояснение под графиком'"
9. Проверить глазами в браузере, что всё выглядит как надо.