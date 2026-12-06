
## 生产环境初始化

项目内置一键初始化脚本：

```bash
bash scripts/deploy.sh
```

注意：该脚本不会在 `git pull` 后自动触发。每次部署更新后需要手动执行一次。

### 手工打包覆盖部署（非 Git）

如果通过打包上传并覆盖服务器文件，发布包应排除以下服务器配置和运行时目录，并保留服务器上的现有内容：

- `.env`：生产环境配置。
- `storage/`：缓存、日志、会话和上传文件等运行时数据。
- `bootstrap/cache/`：Laravel 生成的缓存文件；更新后按需由 Artisan 重新生成。

如果由 `root` 解压或覆盖文件，部署后应将 Laravel 可写目录的所有权恢复给站点运行用户（本项目默认 `www`），不要把整个项目代码目录都改成该用户所有：

```bash
cd /www/wwwroot/your-domain.com
chown -R www:www storage bootstrap/cache
```

更新后需要执行 Artisan 命令时，也使用站点运行用户，例如：

```bash
sudo -u www php artisan optimize:clear
```

手工覆盖部署后，用站点运行用户重建 Filament 组件缓存，避免前台请求重复扫描后台组件。运行 `scripts/deploy.sh` 时会自动生成这份缓存。

```bash
sudo -u www /www/server/php/83/bin/php artisan filament:cache-components
```

部署验收时确认可写目录没有意外的 `root` 所有者，并确认 `www` 可以写缓存目录：

```bash
find storage bootstrap/cache -not -user www -ls
sudo -u www test -w storage/framework/cache/data && echo "cache writable"
```

不要用 `chmod 777` 规避权限问题；解压后由 `root` 新建的缓存子目录也必须归站点运行用户管理，否则计划任务可能无法创建文件缓存锁。

### PHP / 目录可配置说明
`bash scripts/deploy.sh` 默认使用：
- `PHP_BIN=/www/server/php/83/bin/php`
- `APP_DIR=仓库根目录（脚本自动推导）`
- `WEB_USER/WEB_GROUP` 自动优先使用 `www`，若不存在则使用 `www-data`

如果新服务器路径不同，可在执行时覆盖：

```bash
PHP_BIN=/usr/bin/php8.3 APP_DIR=/www/wwwroot/your-domain.com bash scripts/deploy.sh
```

如果需要显式指定权限用户组：

```bash
PHP_BIN=/usr/bin/php8.3 APP_DIR=/www/wwwroot/your-domain.com WEB_USER=www-data WEB_GROUP=www-data bash scripts/deploy.sh
```

首次执行前请确认：

1. 复制 `.env.production.example` 为 `.env`（若 `.env` 不存在，脚本也会自动复制）。
2. 在 `.env` 中显式设置 `APP_NAME`（不要保留默认占位值）。
3. 在 `.env` 中填写真实生产数据库配置（不要使用占位密码）。
4. Web 站点根目录指向 `public`，并启用 Laravel 伪静态规则。
5. **项目要求 PHP >= 8.3.0**，服务器如有多个 PHP 版本，请确保 `PHP_BIN` 指向 8.3 可执行文件。
6. 由于 Filament / Livewire 运行时需要前端资产，请确保 `public/vendor/livewire` 目录可写，部署脚本会自动发布 Livewire 静态前端资源。

### 应用名配置（APP_NAME）
应用品牌名通过环境变量 `APP_NAME` 配置，业务代码统一通过 Laravel 配置读取（`config('app.name')`）。

建议在首发部署时直接设置为目标品牌名，例如：

```env
APP_NAME="Zorai Radar"
```

注意：应用名包含空格时必须使用引号，否则会触发 dotenv 解析错误。

项目默认回退值为 `Zorai Radar`（见 `config/app.php`），生产环境仍应显式设置 `APP_NAME`。

修改 `APP_NAME` 后，为确保线上立即生效，请至少执行：

```bash
PHP_BIN=/usr/bin/php8.3 php artisan config:clear
PHP_BIN=/usr/bin/php8.3 php artisan config:cache
```

### 品牌文案占位符规范
为避免再次出现硬编码品牌名，新增/修改文案请遵循以下规则：

1. 多语言文案统一使用 `:app_name` 占位符，例如：
   - `'meta_title' => 'Dashboard | :app_name'`
   - `'share_text' => ':app_name referral invite'`
2. Blade 渲染翻译时统一传入：
   - `__('pages.xxx.yyy', ['app_name' => config('app.name')])`
3. 非翻译场景（导航品牌、页面局部标题）统一读取：
   - `config('app.name')`
4. 测试断言优先用配置驱动断言，避免绑定固定品牌字面量。

脚本会自动执行：`composer install --no-dev`、`key:generate`、数据库迁移、默认执行 `db:seed --force`、Livewire 资产发布、`storage/bootstrap` 权限修复，以及 Laravel 缓存重建（`optimize:clear` / `optimize`）。

另外，部署脚本默认会自动写入并启用客户端环境拦截相关 `.env` 配置（幂等覆盖）：

1. `CLIENT_ENV_ENABLED=true`
2. `CLIENT_ENV_MIDDLEWARE_ENABLED=true`
3. `CLIENT_ENV_DECISION_ENABLED=true`
4. `CLIENT_ENV_DECISION_MODE=enforce`（可改）

可选环境变量：

1. `CLIENT_ENV_BOOTSTRAP_ON_DEPLOY=0`：跳过这段自动写入
2. `CLIENT_ENV_MODE_ON_DEPLOY=shadow|enforce`：控制部署时写入的决策模式（默认 `enforce`）

示例：

```bash
CLIENT_ENV_MODE_ON_DEPLOY=shadow bash scripts/deploy.sh
```

```bash
CLIENT_ENV_BOOTSTRAP_ON_DEPLOY=0 bash scripts/deploy.sh
```

另外，部署脚本会自动幂等写入 Laravel Scheduler 的 crontab（每分钟执行一次 `php artisan schedule:run`），默认开启，可通过环境变量关闭：

```bash
INSTALL_SCHEDULER_CRON=0 bash scripts/deploy.sh
```

部署脚本默认会写入结算调度配置（可通过环境变量覆盖）：

1. `SETTLEMENT_ENABLED=true`
2. `SETTLEMENT_RUN_AT=00:05`
3. `SETTLEMENT_TIMEZONE=Asia/Shanghai`

可关闭该自动写入：

```bash
SETTLEMENT_BOOTSTRAP_ON_DEPLOY=0 bash scripts/deploy.sh
```

可覆盖默认值：

```bash
SETTLEMENT_RUN_AT_ON_DEPLOY=00:10 SETTLEMENT_TIMEZONE_ON_DEPLOY=Asia/Shanghai bash scripts/deploy.sh
```

如需注册额外自动任务（除 Laravel Scheduler 外），可在 `scripts/cron.tasks` 追加 cron 行；部署时会自动幂等注册。支持占位符：

1. `{{APP_DIR}}`
2. `{{PHP_BIN}}`

也可通过环境变量改任务文件位置：

```bash
CRON_TASKS_FILE=scripts/cron.tasks bash scripts/deploy.sh
```

建议部署后检查：

```bash
crontab -l
php artisan schedule:list
```

部署脚本会自动校验：

1. `crontab` 中存在当前项目的 `schedule:run` 条目
2. `php artisan schedule:list` 中存在 `settlement:daily`

数据库说明：

1. `migrate --force` 只负责表结构迁移（创建/更新表），不会同步开发环境里的业务数据。
2. 如需同步开发环境数据，需手动导入 SQL 备份。
3. 已迁移过表结构时，导入“完整备份（含 CREATE TABLE）”通常会因表已存在报错，不会自动覆盖。
4. 导入“仅数据 SQL（INSERT）”通常是追加或按唯一键冲突报错，也不会自动覆盖旧数据。
5. 若目标是“完全覆盖线上数据”，需要先手动清库/清表，再导入备份。

服务器常用流程（拉取代码后）：

```bash
git pull
cp -n .env.production.example .env
# 编辑 .env，填写真实 DB 配置
PHP_BIN=/usr/bin/php8.3 APP_DIR=/www/wwwroot/your-domain.com bash scripts/deploy.sh
```

**部署故障排除：**
- 如遇到 "PHP Fatal error: Uncaught RuntimeException: Composer detected issues in your platform: Your Composer dependencies require a PHP version ">= 8.3.0""，请将 `PHP_BIN` 指向 PHP 8.3，例如：`PHP_BIN=/usr/bin/php8.3`
- 如遇到 "Your local changes to the following files would be overwritten by merge"，请先备份或清理 `public/build/` 目录下的文件，然后重新执行 `git pull`
- 如果后台打开后出现 `/livewire/livewire.min.js` 404，请检查 Nginx 是否把 `/livewire` 请求转发给 Laravel；也可以直接运行 `PHP_BIN=/usr/bin/php8.3 php artisan livewire:publish --assets` 以生成 `public/vendor/livewire` 静态前端资源。

### 后台空白页修复
- 如果后台打开后显示空白，并且浏览器控制台报 `/livewire/livewire.min.js` 404，说明 Livewire 前端资源未正确发布或 `/livewire` 路径没有被 Laravel 处理。
 解决步骤：
  1. 进入服务器目录：`cd /www/wwwroot/your-domain.com`
  2. 拉取最新代码：`git pull origin main`
  3. 运行部署脚本：`PHP_BIN=/usr/bin/php8.3 APP_DIR=/www/wwwroot/your-domain.com bash scripts/deploy.sh`
  4. 如果需要手动修复，可以执行：`PHP_BIN=/usr/bin/php8.3 php artisan livewire:publish --assets` 和 `PHP_BIN=/usr/bin/php8.3 php artisan optimize:clear`
  5. 确认 Nginx 伪静态规则生效，`public` 目录为站点根，并且 `/livewire` 请求能被 Laravel 路由处理。
- 这个问题通常不是代码业务逻辑出错，而是部署后 Livewire 资源未发布或服务端 rewrite 配置不正确。

### 主题配置
项目支持多风格切换，默认科技风格（tech），可选商务风格（business）。

- 配置文件：`config/themes.php`
  ```php
  return [
      'active' => env('APP_THEME', 'tech'),
      'available' => ['tech', 'business'],
  ];
  ```
- 在 `.env` 中设置 `APP_THEME=business` 可切换到商务风格。
- 前端支持实时切换（首页右下角按钮），并保存到浏览器 localStorage。

### 字体规范（5 档）
当前项目前端字体统一使用 5 档语义类，禁止在 Blade 中新增 `text-sm`、`text-xl`、`text-[...]` 这类直接字号写法。

统一入口：
- 根字号：`resources/css/app.css` 中 `html { font-size: clamp(...) }`
- 5 档类：`text-scale-micro` / `text-scale-body` / `text-scale-ui` / `text-scale-title` / `text-scale-display`

使用规范：

| 类名 | 用途 | 推荐场景 | 不要用于 |
|---|---|---|---|
| `text-scale-micro` | 微字 | 标签、角标、状态提示、次要辅助说明 | 正文段落、按钮主文案 |
| `text-scale-body` | 正文 | 页面段落、表单标签、列表说明、默认内容文本 | 大标题、金额主数值 |
| `text-scale-ui` | 交互文案 | 按钮、导航、Tab、可点击入口文案 | 长段正文、主标题 |
| `text-scale-title` | 小标题 | 卡片标题、模块标题、关键数值标题 | 页面主标题（H1） |
| `text-scale-display` | 大标题 | 页面主标题、首页关键数据大数字 | 次要信息、表单说明 |

落地示例：
```blade
<h1 class="text-scale-display font-semibold">产品市场</h1>
<h2 class="text-scale-title font-semibold">可购买产品</h2>
<p class="text-scale-body text-theme-secondary">请选择产品后继续操作。</p>
<button class="text-scale-ui font-semibold">立即购买</button>
<span class="text-scale-micro text-theme-secondary">更新于 2 分钟前</span>
```

PR 自检（字体相关）：
1. 页面中不新增 `text-sm`/`text-xl`/`text-[...]` 直接字号类。
2. 仅从 5 档语义类中选字号。
3. 大标题只用 `text-scale-display`，按钮只用 `text-scale-ui`，正文默认 `text-scale-body`。

### 推荐返利 MVP
推荐返利功能支持两级提成，邀请码通过 `invite_code` 参数进入站点后，会使用 session、signed cookie 和注册表单隐藏字段兜底保存，适配钱包内置浏览器。

后台配置：
- 入口：`/admin/referral-commission-settings/1/edit`
- 比例存储为小数，例如 `0.05` 表示 5%，`0.02` 表示 2%
- 校验规则：`0 <= 二级比例 <= 一级比例 < 1`

环境变量：
```env
REFERRAL_ENABLED=true
REFERRAL_GO_LIVE_DATE=2026-04-15
REFERRAL_BUSINESS_TIMEZONE=Asia/Shanghai
SETTLEMENT_ENABLED=true
SETTLEMENT_RUN_AT=00:05
SETTLEMENT_TIMEZONE=Asia/Shanghai
```

触发口径：
- 主链路：产品收益结算完成后，系统即时触发推荐提成发放。
- 兜底链路：可手动执行批处理命令补跑历史遗漏提成。

兜底补跑命令：
```bash
php artisan referral:commission-process
```

结算命令（手动补跑某日）：
```bash
php artisan settlement:daily --date=2026-04-16
```

部署后如果启用该功能，需要先执行数据库迁移，再在后台确认提成比例配置与结算调度配置。


## 推送到 GitHub

cd /Users/linke/hui/icon-market

# 已经 build/test 过可跳过；不放心就再跑一遍
npm run build

# 添加所有改动，但排除本地日志文件
git add -A
git restore --staged "public/日志.txt"
git restore "public/日志.txt"

git commit -m "-index"
git push origin main

## ssh推送
ssh -T git@github.com
git push origin main


## 服务器端更新：
cd /www/wwwroot/zorai.sbs

# 拉取修复代码
git pull origin main
PHP_BIN=/usr/bin/php8.3 php artisan optimize:clear
# 推荐：走统一部署脚本（默认执行 composer + migrate + seed + optimize）
PHP_BIN=/usr/bin/php8.3 APP_DIR=/www/wwwroot/your-domain.com bash scripts/deploy.sh

# 首次初始化数据库并校验编码时（可选）
# DB_ROOT_PASSWORD 请替换为服务器 root 密码
DB_INIT_ENABLED=1 DB_ROOT_PASSWORD='你的数据库root密码' PHP_BIN=/usr/bin/php8.3 APP_DIR=/www/wwwroot/your-domain.com bash scripts/deploy.sh

# 如需跳过种子导入（例如后续增量发布）
RUN_SEEDER=0 PHP_BIN=/usr/bin/php8.3 APP_DIR=/www/wwwroot/your-domain.com bash scripts/deploy.sh

# 管理员账号会随 seeder 写入（来自 database/seeders/data/admin_user.json）
# 如需临时覆盖管理员密码，可额外传 ADMIN_SEED_PASSWORD

# 仅手动执行关键步骤（备用）
PHP_BIN=/usr/bin/php8.3 php artisan migrate --force
PHP_BIN=/usr/bin/php8.3 php artisan optimize:clear

# 管理后台
https://xxxxxx.com/admin
# 客服后台
https://xxxxxx.com/stream-chat-agent


mkdir -p /www/wwwroot/zorai.sbs
cd /www/wwwroot/zorai.sbs

# 首次拉取
git clone https://github.com/shenzhen0008/icon.git .

# 配置生产环境文件
cp .env.production.example .env
# 编辑 .env（APP_URL / DB_* / STREAM_CHAT_* / WEB3_WALLETCONNECT_PROJECT_ID）

# 项目名称
配置位置：在 .env 设置 APP_NAME，config/app.php 只负责读取：envAPP_NAME="你的项目名"

最佳时机：部署脚本执行前就填好，这样首轮缓存/启动就是正确名称。
也可以部署后再改：可以，但改完必须重建配置缓存才会生效。

# 首发部署
PHP_BIN=/usr/bin/php APP_DIR=/www/wwwroot/zorai.sbs WEB_USER=www-data WEB_GROUP=www-data bash scripts/deploy.sh

打开宝塔 软件商店 -> PHP 8.3 -> 设置 -> 禁用函数（disable_functions）
把 putenv 从禁用列表删除。
在宝塔 PHP 8.3 的 disable_functions 里移除 exec

同时检查 proc_open、proc_close 不在禁用列表里
宝塔 PHP 8.3 扩展里启用 fileinfo，然后重启 PHP
安装/启用 mbstring（宝塔里给 PHP 8.3 安装扩展

重启php8.3
/etc/init.d/php-fpm-83 restart




cd /Users/linke/Creator-social
git remote set-url origin git@github.com:shenzhen0008/Creator-social.git
git remote -v
git push origin main


用户协议和隐私协议批量改品牌名
/privacy
/terms

最简单的修复就是把生产站 /privacy 和 /terms 的所有语言源文件里，精确匹配的 Zorai AI 批量替换为 Cryptoarb AI

统计 /privacy 和 /terms 各语言源文件里精确匹配 Zorai AI 的次数，并列出每个命中文件。
cd /www/wwwroot/cryptoarbai.com &&
grep -oHF -- 'Zorai AI' resources/content/legal/{privacy,terms}.*.md |
awk -F: '
  { count[$1]++; total++ }
  END {
    for (file in count) printf "%3d 次  %s\n", count[file], file
    printf "合计：%d 次，涉及 %d 个文件\n", total, length(count)
  }
'

替换执行
cd /www/wwwroot/cryptoarbai.com &&
backup=$(mktemp -d /root/cryptoarbai-legal-backup.XXXXXX) &&
cp -a resources/content/legal/{privacy,terms}.*.md "$backup/" &&
echo "备份目录：$backup" &&
grep -lZF -- 'Zorai AI' resources/content/legal/{privacy,terms}.*.md |
  xargs -0 -r sed -i 's/Zorai AI/Cryptoarb AI/g'


服务器拉取github
cd /www/wwwroot/zorai.sbs
git status --short --branch
git pull --ff-only origin main

清除 Blade 视图缓存并确认当前提交：
php artisan migrate --force
php artisan view:clear
git log -1 --oneline




