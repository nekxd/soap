# SOAP Search Backend — Деплой на VPS

Инструкция по развёртыванию поискового бэкенда на VPS для постоянного онлайн-доступа.

---

## 1. Oracle Cloud Free Tier (РЕКОМЕНДУЕТСЯ)

**Почему Oracle Cloud:**
- Бесплатно навсегда (Always Free Tier)
- 2 VM с ARM CPU (Ampere A1) — до 4 ядер, 24GB RAM
- Или 2 AMD VM — 1 ядро, 1GB RAM каждая
- 200GB Block Storage
- 10TB трафика в месяц
- Работает из России (доступ есть)

### Шаг 1: Регистрация
1. Зайди на https://cloud.oracle.com/
2. Нажми **Sign Up for Free Account**
3. Введи email, страну, номер телефона
4. **Важно:** нужна банковская карта (не списывается ничего, только проверка)
5. Выбери регион: **Germany Central (Frankfurt)** или **UK South (London)**

### Шаг 2: Создание VM
1. В консоли выбери **Compute → Instances**
2. Нажми **Create Instance**
3. Настройки:
   - **Image:** Ubuntu 22.04 (или 20.04)
   - **Shape:** VM.Standard.A1.Flex (ARM) — 2 OCPU, 12GB RAM (бесплатно)
   - **Network:** оставь по умолчанию (создаст VCN)
   - **Add SSH keys:** сгенерируй пару ключей (сохрани приватный ключ!)
4. **Create**

### Шаг 3: Настройка Firewall
1. В консоли VM → **Attached VCNs** → твоя VCN
2. **Security Lists → Default Security List**
3. **Add Ingress Rule:**
   - Source CIDR: `0.0.0.0/0`
   - Destination Port: `8090`
   - Protocol: TCP
4. Сохрани

### Шаг 4: SSH подключение
```bash
# Windows (PowerShell)
ssh -i path\to\private_key.pem ubuntu@<PUBLIC_IP>

# Linux/Mac
chmod 600 private_key.pem
ssh -i private_key.pem ubuntu@<PUBLIC_IP>
```

### Шаг 5: Установка Node.js и запуск
```bash
# Обновляем систему
sudo apt update && sudo apt upgrade -y

# Устанавливаем Node.js 20.x
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs git

# Проверяем
node -v
npm -v

# Клонируем репозиторий
cd ~
git clone https://github.com/nekxd/soap.git
cd soap

# Запускаем backend
node search_backend.js 8090
```

### Шаг 6: Автозапуск через systemd
```bash
# Создаём systemd service
sudo nano /etc/systemd/system/soap-search.service
```

Вставь:
```ini
[Unit]
Description=SOAP Search Backend
After=network.target

[Service]
Type=simple
User=ubuntu
WorkingDirectory=/home/ubuntu/soap
ExecStart=/usr/bin/node /home/ubuntu/soap/search_backend.js 8090
Restart=always
RestartSec=10
StandardOutput=journal
StandardError=journal

[Install]
WantedBy=multi-user.target
```

Сохрани (Ctrl+O, Enter, Ctrl+X) и запусти:
```bash
sudo systemctl daemon-reload
sudo systemctl enable soap-search
sudo systemctl start soap-search
sudo systemctl status soap-search
```

### Шаг 7: Проверка
```bash
curl http://localhost:8090/api/search?q=test
curl http://<PUBLIC_IP>:8090/api/search?q=test
```

Теперь добавь в `search.html`:
```javascript
var SEARCH_APIS = [
  'http://<PUBLIC_IP>:8090',  // Oracle Cloud VPS
  'https://comely-profound-jennet.cloudpub.ru',
  'https://eager-sloths-exist.loca.lt'
];
```

---

## 2. Render.com (Автоматический деплой)

**Плюсы:**
- Бесплатный tier (750 часов в месяц)
- Автодеплой из GitHub
- HTTPS из коробки
- Просто настроить

**Минусы:**
- Засыпает после 15 минут неактивности (первый запрос медленный)
- Работает из России (но могут заблокировать)

### Шаги:
1. Зайди на https://render.com/
2. **Sign Up** через GitHub
3. **New → Web Service**
4. Подключи репозиторий `nekxd/soap`
5. Настройки:
   - **Name:** `soap-search-backend`
   - **Environment:** Node
   - **Build Command:** (пусто)
   - **Start Command:** `node search_backend.js 8090`
   - **Port:** `8090`
   - **Plan:** Free
6. **Create Web Service**

Render даст URL типа `https://soap-search-backend.onrender.com` — добавь его в `SEARCH_APIS`.

---

## 3. Railway.app

**Плюсы:**
- $5 кредитов в месяц бесплатно
- Автодеплой из GitHub
- Не засыпает (в отличие от Render)

### Шаги:
1. https://railway.app/
2. **Sign Up** через GitHub
3. **New Project → Deploy from GitHub repo**
4. Выбери `nekxd/soap`
5. Railway автоматически определит Node.js
6. В настройках:
   - **Start Command:** `node search_backend.js 8090`
   - **Port:** `8090`
7. **Generate Domain** — получишь URL типа `soap-xxxxx.up.railway.app`

---

## 4. Fly.io

**Плюсы:**
- 3 VM бесплатно (256MB RAM каждая)
- Не засыпает
- Быстрые серверы по всему миру

### Установка CLI:
```bash
# Windows (PowerShell)
iwr https://fly.io/install.ps1 -useb | iex

# Linux/Mac
curl -L https://fly.io/install.sh | sh
```

### Деплой:
```bash
cd C:\Users\yandhiev\mailru-2010

# Логин
fly auth login

# Создаём приложение
fly launch --name soap-search --region fra --no-deploy

# Редактируем fly.toml
nano fly.toml
```

Вставь:
```toml
app = "soap-search"
primary_region = "fra"

[build]

[http_service]
  internal_port = 8090
  force_https = false
  auto_stop_machines = false
  auto_start_machines = true
  min_machines_running = 1

[[vm]]
  size = "shared-cpu-1x"
  memory = "256mb"
```

```bash
# Деплой
fly deploy

# Получаешь URL: https://soap-search.fly.dev
```

---

## 5. Glitch.com (Самый простой)

1. https://glitch.com/
2. **New Project → Import from GitHub**
3. Укажи `https://github.com/nekxd/soap`
4. В `package.json` добавь:
```json
{
  "name": "soap-search",
  "version": "1.0.0",
  "scripts": {
    "start": "node search_backend.js 8090"
  }
}
```
5. Glitch даст URL типа `https://soap-search.glitch.me`

**Минус:** засыпает после 5 минут неактивности.

---

## Итоговая конфигурация search.html

После деплоя на VPS и облачные платформы обнови `search.html`:

```javascript
var SEARCH_APIS = [
  'http://<ORACLE_CLOUD_IP>:8090',           // Oracle Cloud VPS (стабильно)
  'https://soap-search-backend.onrender.com', // Render (засыпает)
  'https://soap-search.fly.dev',              // Fly.io (не засыпает)
  'https://comely-profound-jennet.cloudpub.ru', // CloudPub (локальный туннель)
  'https://eager-sloths-exist.loca.lt'        // LocalTunnel (резерв)
];
```

---

## Мониторинг и логи

### Oracle Cloud:
```bash
ssh -i key.pem ubuntu@<IP>
sudo journalctl -u soap-search -f
```

### Render/Railway/Fly:
В веб-консоли есть раздел "Logs" — смотри там.

---

## Обновление кода на VPS

```bash
ssh -i key.pem ubuntu@<IP>
cd ~/soap
git pull origin main
sudo systemctl restart soap-search
```

---

## Troubleshooting

**Oracle Cloud: порт не открывается**
```bash
# Открываем порт в Ubuntu firewall
sudo iptables -I INPUT -p tcp --dport 8090 -j ACCEPT
sudo netfilter-persistent save
```

**Backend не запускается:**
```bash
# Проверяем логи
sudo journalctl -u soap-search -n 50

# Проверяем процесс
ps aux | grep node
```

**Google блокирует VPS:**
Добавь случайную задержку между запросами в `search_backend.js`:
```javascript
await new Promise(r => setTimeout(r, Math.random() * 1000 + 500));
```

---

Готово! Теперь у тебя есть стабильный backend на VPS + облачные резервы.
