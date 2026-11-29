'use strict';

/* Hermes (PHP) — Словарь русского языка (загружается динамически, locale = ru).
   Плоские ключи, неймспейсы на английском. Значения = отображаемые строки. */

window.HERMES_I18N.ru = {
  // --- Экран входа ---
  'login.tab_login': 'Вход',
  'login.tab_register': 'Создать аккаунт',
  'login.identifier': 'Логин',
  'login.password': 'Пароль',
  'login.signin': 'Войти',
  'login.oidc': 'Войти через OIDC',
  'login.username': 'Имя пользователя',
  'login.password_min': 'Пароль (мин. 6 символов)',
  'login.create_account': 'Создать аккаунт',
  'login.or': 'или',
  'login.register_subtitle': 'Войдите или создайте аккаунт, чтобы продолжить.',
  'login.login_subtitle': 'Войдите, чтобы продолжить.',
  'login.config_error': 'Не удалось загрузить конфигурацию: {msg}',

  // --- Боковая панель ---
  'sidebar.new_saved': 'Новая сохранённая беседа',
  'sidebar.new_btn': 'Новая',
  'sidebar.ephemeral': 'Временная беседа (не сохраняется)',
  'sidebar.amphores': 'Амфоры',
  'sidebar.amphores_info': 'Амфоры — это настраиваемые контексты (системный промпт), меняющие поведение ИИ. 🌐 = глобальная (общая) · 👤 = личная (видна только вам).',
  'sidebar.amphore_edit': 'Редактировать амфору',
  'sidebar.amphore_delete': 'Удалить выбранную амфору',
  'sidebar.amphore_create': 'Создать амфору',
  'sidebar.conversations': 'Беседы',
  'sidebar.leave_ephemeral': 'Выйти из временного режима',

  // --- Шапка ---
  'header.menu': 'Меню',

  // --- Чат ---
  'chat.ephemeral_banner': 'Временный режим — эта беседа не сохраняется',
  'chat.empty': 'Задайте вопрос, чтобы начать.',
  'chat.file_remove': 'Убрать файл',
  'chat.clip': 'Прикрепить файл',
  'chat.placeholder': 'Задайте вопрос...',
  'chat.reasoning': 'Уровень рассуждения',
  'chat.dictation': 'Голосовой диктант',
  'chat.send': 'Отправить',
  'chat.stop': 'Остановить генерацию (Esc)',
  'chat.file_preparing': 'Подготовка файла...',
  'chat.file_upload': 'Отправка файла: {actuel}/{total} чанков',
  'chat.file_processing': 'Обработка файла...',
  'chat.done': 'готово',
  'chat.tts_generate': 'Сгенерировать озвучку',
  'chat.tts_listen': 'Слушать',
  'chat.tts_regenerate': 'Перегенерировать озвучку',
  'chat.download_image': 'Скачать изображение',
  'chat.download': 'Скачать',
  'chat.you': 'Вы',
  'chat.dictation_stop': 'Остановить диктант',
  'chat.dictation_transcribing': 'Идёт расшифровка…',

  // --- Список бесед ---
  'conv.new': 'Новая беседа',
  'conv.rename': 'Переименовать',
  'conv.rename_prompt': 'Новое имя для этой беседы:',
  'conv.delete': 'Удалить',
  'conv.delete_confirm': 'Удалить эту беседу?',

  // --- Меню пользователя ---
  'menu.profile': 'Профиль',
  'menu.config': 'Системная конфигурация',
  'menu.admin': 'Администрирование',
  'menu.logout': 'Выйти',
  'menu.anonymous': 'Аноним',

  // --- Уровни рассуждения ---
  'reasoning.none': 'Нет',
  'raisonnement.minimal': 'Минимальный',
  'reasoning.low': 'Низкий',
  'reasoning.medium': 'Средний',
  'reasoning.high': 'Высокий',
  'reasoning.very_high': 'Очень высокий',
  'reasoning.user': 'Пользователь',
  'reasoning.default': 'По умолчанию',

  // --- Модальное окно амфоры ---
  'amphore.new': 'Новая амфора',
  'amphore.name': 'Имя',
  'amphore.description': 'Описание',
  'amphore.prompt': 'Системный промпт',
  'amphore.cancel': 'Отмена',
  'amphore.save': 'Сохранить',
  'amphore.none': 'Нет (промпт по умолчанию)',
  'amphore.global': '(глобальная)',
  'amphore.delete_confirm': 'Удалить эту амфору?',

  // --- Модальное окно профиля ---
  'profile.title': 'Профиль',
  'profil.theme': 'Тема',
  'profile.light': 'Светлая',
  'profile.dark': 'Тёмная',
  'profile.current_password': 'Текущий пароль',
  'profile.new_password': 'Новый пароль',
  'profile.change_password': 'Сменить пароль',

  // --- Модальное окно конфигурации ---
  'config.title': 'Системная конфигурация',
  'config.cancel': 'Отмена',
  'config.save': 'Сохранить',
  'config.loading': 'Загрузка…',
  'config.load_error': 'Ошибка загрузки конфигурации.',
  'config.unstructured_section': 'Раздел без структуры.',
  'config.yes': 'Да',
  'config.no': 'Нет',
  'config.empty': '— пусто —',
  'config.saving': 'Сохранение…',

  // --- Модальное окно администрирования ---
  'admin.title': 'Администрирование',
  'admin.accounts': 'Аккаунты',
  'admin.global_amphores': 'Глобальные амфоры',
  'admin.username_ph': 'Имя пользователя',
  'admin.password_ph': 'Пароль',
  'admin.create': 'Создать',
  'admin.admin_status': 'Статус админа',
  'admin.badge_admin': 'админ',
  'admin.opt_user': 'пользователь',
  'admin.opt_admin': 'админ',
  'admin.active': 'активен',
  'admin.disabled': 'отключён',
  'admin.inactive': 'неактивен',
  'admin.reset_password': 'Сброс пароля',
  'admin.new_password': 'Новый пароль для {user}:',
  'admin.no_global_amphores': 'Нет глобальных амфор.',
  'admin.edit': 'Изменить',
  'admin.delete_global_amphore': 'Удалить глобальную амфору « {nom} »?',
  'admin.manage_amphores': 'Управляйте глобальными амфорами (создать / изменить / удалить).',
  'admin.new_global_amphore': 'Новая глобальная амфора',

  // --- Уведомления ---
  'toast.theme_error': 'Ошибка сохранения темы',
  'toast.account_created': 'Аккаунт создан, вы можете войти.',
  'toast.conv_error': 'Не удалось загрузить беседу: {msg}',
  'toast.no_conversation': 'Нет бесед.',
  'toast.amphore_saved': 'Амфора сохранена.',
  'toast.amphore_deleted': 'Амфора удалена.',
  'toast.tts_error': 'Ошибка озвучки: {msg}',
  'toast.tts_in_progress': 'Идёт синтез речи…',
  'toast.dictation_too_short': 'Запись слишком короткая.',
  'toast.micro_error': 'Не удалось получить доступ к микрофону: {msg}',
  'toast.no_text': 'В записи не обнаружен текст.',
  'toast.dictation_error': 'Диктант: {msg}',
  'toast.password_changed': 'Пароль изменён.',
  'toast.password_reset': 'Пароль сброшен.',
  'toast.config_saved': 'Конфигурация сохранена.',
  'toast.config_error': 'Ошибка сохранения: {msg}',
  'toast.http_error': 'Ошибка HTTP {code}',

  // --- Выбор языка ---
  'lang.aria': 'Язык',
};
