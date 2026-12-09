# 用户登录时间记录开发实施计划

## 1. 目标与范围

- 管理员可以在后台查看普通用户每次登录的时间。
- 记录每次成功登录的独立历史，不只保留最近一次。
- 记录范围包括普通用户和 Filament 管理员。
- 每条记录只保存用户 ID 和登录时间，不收集 IP、设备、浏览器或其他登录环境信息。
- 本文记录实现范围、代码落点和部署验收要求。

## 2. 登录事件定义

一次登录记录代表系统为用户新建或恢复了一次已认证状态：

- 用户名密码登录成功：记录一次。
- 助记词登录成功：记录一次。
- 记住我令牌自动恢复认证状态：记录一次。
- 登录失败：不记录。
- 已登录用户访问首页、个人中心或其他页面：不记录。
- 同一个已认证会话继续请求页面：不重复记录。
- 管理员通过 Filament 登录：同样记录。

## 3. 数据设计

- 新增登录历史表（建议 `user_login_records`）。
- 表包含 `id`、`user_id` 和 `logged_in_at` 三个字段。`logged_in_at` 保存认证发生时捕获的时间。
- 建立复合索引 `(user_id, logged_in_at)`，支持按用户筛选并按登录时间倒序查询。
- `user_id` 与 `users.id` 类型一致并建立外键。硬删除用户时级联删除登录历史。
- 数据库按 Laravel 标准日期时间格式保存服务端生成的时间值；按应用统一时区转换后展示。不得拼接浏览器时区或依赖服务器默认时区。
- 按项目规则，同步更新 `database/sql/mvp_schema.sql`，新增 migration 必须可回滚。
- 不在 `users` 表增加“最后登录时间”字段作为唯一记录，因为这会覆盖历史登录。

## 4. 写入流程

1. 密码、助记词和 Filament 沿用各自的认证流程，共用一个 `Illuminate\Auth\Events\Login` 监听器作为写入入口。
2. 监听器捕获事件用户的 ID 和 UTC 时间，通过 Laravel `defer(...)->always()` 注册响应发送后的写入回调。所有 guard 和用户角色使用同一规则。登录响应无需等待历史落库。
3. 手动登录勾选「记住我」和凭证自动恢复都可能收到 `remember === true` 的事件，两种情况均按同一规则写入。

验收时确认每次认证建立或恢复恰好写入一条。如果实际发出重复事件，先定位事件来源。

## 5. 管理后台展示

- 在 Filament「用户管理」列表为每个用户提供「登录历史」行操作。若行操作较多，放进现有的「更多」菜单。
- 点击后打开只读弹窗，仅分页查询所选用户的登录记录，按 `latest('logged_in_at')` 倒序展示。
- 只显示登录时间；不增加 IP 或设备列。
- 用户没有登录历史时显示「暂无登录记录」。
- 复用现有 Filament 用户资源和行操作。本期入口设在用户列表。
- 登录历史仅在现有管理员后台权限下可查看，普通用户无权访问。

## 6. 删除与数据保留

- 本期不设计自动清理、导出或统计功能，后续确有数据规模需求时再讨论保留期限。

## 7. 验收与验证

- 成功的用户名密码登录新增一条记录。
- 成功的助记词登录新增一条记录。
- 密码登录勾选「记住我」时，手动登录仍恰好新增一条。
- 密码错误或助记词非法时，新增零条。
- 登录后刷新首页并访问另一个页面，新增零条。
- 切换到另一普通用户登录后，新记录关联新用户，不复用前一用户的记录。
- 记住我凭证有效并恢复登录时恰好新增 1 条；之后刷新/访问页面不重复新增。
- 记住我凭证过期后，需要重新完成成功登录才新增 1 条；失败尝试新增 0 条。
- Filament 管理员成功登录新增一条记录；无需按 guard 或角色过滤。
- 普通用户无权访问登录历史。授权管理员可从用户列表打开该用户的登录历史弹窗，空历史显示「暂无登录记录」。
- 硬删除用户后，其登录历史级联删除。
- 弹窗只展示所选用户的记录，支持按登录时间倒序分页。
- migration 可执行并可回滚；回滚后相关表、外键和索引移除；`database/sql/mvp_schema.sql` 与结构保持同步。
- 按项目质量门运行 `php artisan test` 和 `npm run build`。

## 8. 实施文件清单

| 操作 | 文件 | 交付内容 |
| --- | --- | --- |
| 新增 | `database/migrations/<实施时间>_create_user_login_records_table.php` | 创建三字段表、复合索引与级联外键，回滚时删除该表 |
| 修改 | `database/sql/mvp_schema.sql` | 在 `users` 定义之后同步新表，保持字段、索引及外键一致 |
| 新增 | `app/Modules/User/Models/UserLoginRecord.php` | Eloquent 模型，关闭自动时间戳，将 `logged_in_at` 转为日期时间 |
| 新增 | `app/Modules/User/Listeners/RecordUserLogin.php` | `handle(Login $event): void`，捕获用户 ID 和 UTC 时间并注册响应后回调 |
| 修改 | `app/Providers/AppServiceProvider.php` | 在 `boot()` 内显式注册一次监听器，核对事件发现与缓存后的注册结果 |
| 修改 | `app/Filament/Resources/Users/Tables/UsersTable.php` | 新增 `view_login_history` 行操作，授权后按所选用户分页查询 |
| 新增 | `resources/views/filament/users/login-history-modal.blade.php` | 显示登录时间、空状态和分页控件，复用账单弹窗模式 |
| 新增 | `tests/Feature/Modules/User/UserLoginHistoryTest.php` | 验证真实认证写入、会话恢复、失败场景及删除行为 |
| 新增 | `tests/Feature/Modules/User/AdminUserLoginHistoryTest.php` | 验证后台授权、用户隔离、时间显示与弹窗翻页 |

## 9. 数据库与代码契约

| 字段或约束 | MySQL 5.7 定义 |
| --- | --- |
| `id` | `BIGINT UNSIGNED` 自增主键 |
| `user_id` | `BIGINT UNSIGNED NOT NULL`，引用 `users.id`，`ON DELETE CASCADE` |
| `logged_in_at` | `DATETIME NOT NULL`，应用写入 UTC，精度到秒 |
| 查询索引 | `INDEX (user_id, logged_in_at)` |

Migration 使用 Schema Builder 的 `id()`、`foreignId()`、`dateTime()`、`index()` 与 `cascadeOnDelete()`。每次认证都可新增记录，因此用户和时间的复合索引允许重复值。同秒记录按 `id DESC` 补充排序，便于稳定翻页。上线后从新事件开始积累记录。回滚 migration 会删除已积累的历史。

监听器从事件取出项目的 `App\Models\User`，先捕获主键和 `now('UTC')`，由延后回调创建 `UserLoginRecord`。`always()` 让回调在认证成功后的页面响应报错时仍可执行。写入失败由 Laravel 异常报告机制记录，已发送的登录响应不受影响。

本期复用 Laravel 的请求结束回调，无需配置队列或 worker。回调仍占用当前 PHP worker。部署时需验证实际运行环境先发送响应，再执行回调。记录可能短暂延迟显示，进程中断或写入失败时可能丢失当次记录。

后台查询在 Filament 行操作回调中执行，Blade 只渲染查询结果。查询形态为 `where('user_id', $record->getKey())->latest('logged_in_at')->latest('id')->simplePaginate(15, ['logged_in_at'], 'loginHistoryPage')`。弹窗提供上一页和下一页，并在每次打开时重置到第一页。时间渲染沿用现有账单弹窗的业务时区和 `Y-m-d H:i:s` 格式。

## 10. 接口与权限

| 入口 | 契约 |
| --- | --- |
| `POST /login` | 沿用密码登录的请求、响应和跳转，成功认证由监听器记录 |
| `POST /login/mnemonic` | 沿用助记词校验和响应，成功认证由同一监听器记录 |
| `POST /register` | 现有注册流程成功后调用 `Auth::login()`，因此首次自动登录也记一条 |
| 记住我与 Filament 登录 | 沿用各自的 Laravel 认证流程，共用 `Login` 事件 |
| 后台读取 | 复用 Filament 用户列表的 Livewire 行操作与分页交互，无需新增 REST 路由 |

行操作复用现有 `access-admin` Gate。所选用户来自 Filament 行记录，查询始终绑定其主键。每次打开及翻页均沿用面板与行操作授权，弹窗只渲染登录时间。

## 11. 开发顺序与交付

1. **建表。** 编写 migration 和同步 SQL，先在隔离的测试数据库验证迁移、回滚和级联删除。
2. **接入监听器。** 创建模型、注册 `RecordUserLogin`。检查 `php artisan event:list` 中注册一次，再验证密码、助记词、注册后自动登录、Filament 登录和记住我恢复。记住我用真实有效凭证触发恢复，清除会话但保留记住我 Cookie，再访问一次需要认证的页面。
3. **接入后台。** 在用户列表添加行操作与只读视图。用两位用户的记录和超过一页的数据验证隔离、换用户重置页码、同秒排序与分页。覆盖非管理员访问和空历史。
4. **跑质量门。** 在项目要求的测试环境运行 `php artisan test` 和 `npm run build`，记录结果。上线时先应用建表迁移，再启用监听器及后台入口，确保旧版本与新表能并存。
5. **安排回滚。** 先撤回监听器与后台入口，再决定是否回滚迁移。需保留已积累的历史时保留新表。

## 12. 已知限制

- 本方案只记录服务端识别到的认证建立/恢复时间，不代表用户实际开始浏览或操作的时间。`logged_in_at` 为服务端时间，依应用统一时区规则展示。
- 不记录登录来源信息，因此无法据此判断登录位置或设备。
- 在实际部署方式下验证响应发送前尚未写入历史。让回调延迟或模拟插入失败，确认浏览器仍能收到登录响应，并确认写入失败会被报告。

## 13. 验证记录

- MySQL 5.7 专项测试通过，覆盖密码、助记词、注册后自动登录、Filament 登录、记住我恢复、重复访问、写入异常及后台权限和分页。
- MySQL 5.7 已验证新表迁移回滚和重新应用。将 `mvp_schema.sql` 导入空测试库后，确认三字段表、复合索引和级联外键均已创建。`npm run build` 已通过。
- 修正订单冻结、余额调整、自定义余额展示和交易记录英文文案的测试后，`php artisan test` 在 MySQL 5.7 上全量通过（369 项）。
- 应用层测试确认生成登录响应时尚未写入历史。实际部署环境的响应发送时序待验证。
