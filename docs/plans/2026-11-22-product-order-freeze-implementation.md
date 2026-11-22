# 产品订单冻结开发实施文档

需求依据：[产品订单冻结开发方案](./2026-11-22-product-order-freeze-design.md)。以下路径相对仓库根目录。新增文件名及方法签名为实施约定。

## 1. 入口与接口

| 调用方 | 接口 | 输入与输出 |
| --- | --- | --- |
| Filament 后台 | 新增产品订单列表 `/admin/positions`，行操作 `freeze`、`unfreeze` | 行记录绑定订单 ID，登录会话提供管理员身份。冻结提交 `status_label` 和 `reason`；解冻只确认。成功后刷新该行，失败显示具体错误。 |
| Position 服务 | `ManagePositionFreezeService::freeze(User $actor, int $positionId, string $statusLabel, string $reason): Position`；`unfreeze(User $actor, int $positionId): Position` | 通过 Policy 授权；校验失败用 `ValidationException`，越权用 Laravel 授权异常，不存在的订单按现有约定处理。返回已更新订单。 |
| 用户订单列表 | 现有 `GET /me/orders` | 产品订单视图数据增加 `is_frozen` 和 `freeze_status_label`。预约及资金订单沿用现有输出。 |
| 用户订单详情 | 现有 `GET /me/positions/{position}` | 对订单所有者展示冻结理由，解冻后显示有效到期时间。 |
| 调度、后台结算与重跑 | 现有 `settlement:daily` 及 `DailySettlementService` 三个公开入口 | 保留结算日期入参及返回约定。按日期在服务内部解析统一的批次判定时间。 |

后台动作复用 Filament 表单与通知。短说明和详细理由均必填，修剪首尾空白后分别限制为 1–12 和 1–500 字符。使用现有 `access-admin` 能力实现 `PositionPolicy::viewAny / freeze / unfreeze`；详情继续使用所有者限定的 `view`。冻结 Action 使用 Filament 原生 TextInput 和 Textarea，先修剪首尾空白，再执行必填及长度校验。服务重复校验输入，并在持锁后检查状态。遇到重复或过期操作，Action 捕获业务校验异常，以危险通知显示具体错误并刷新订单行。授权异常沿用框架处理。复用现有路由和 Livewire 交互，无需独立 JSON API。

## 2. 数据库

| 表 | 字段和约束 |
| --- | --- |
| `positions` | 新增可空 `frozen_at DATETIME(6)`、`current_expires_at DATETIME(6)`。存量保留 NULL，首次冻结再固化。到期筛选实际需要时再加索引。 |
| `position_freeze_logs` | `id BIGINT UNSIGNED` 主键，`position_id BIGINT UNSIGNED`，`admin_user_id BIGINT UNSIGNED`，`action VARCHAR(16)`，`status_label VARCHAR(12) NULL`，`reason VARCHAR(500) NULL`，`action_at DATETIME(6)`，`effective_expires_at DATETIME(6)`。索引 `(position_id, action_at, id)`。动作取 `freeze` 或 `unfreeze`。 |
| `settlement_batches` | 若核对后无可复用记录，新增 `id BIGINT UNSIGNED` 主键，`settlement_date DATE NOT NULL UNIQUE`，`evaluated_at DATETIME(6) NOT NULL`。用结算日唯一键协调并发。批次初始化在单笔入账事务外直接尝试插入，遇到该唯一键的 1062 冲突后普通 SELECT 读取已有记录。对 1213 死锁有限重试，其余异常继续抛出。不对缺失日期行先加锁。 |

新迁移与 `database/sql/mvp_schema.sql` 同步，回滚按依赖逆序。审计记录应保留操作者 ID，删除用户或订单时避免级联抹掉审计，实施时核对现有删除路径和外键策略。时间字段由应用显式写入。若字段使用 SQL 时间默认值，精度与列一致，例如 DATETIME(6) 对应 CURRENT_TIMESTAMP(6)。确认 Eloquent 的数据库写入格式为 Y-m-d H:i:s.u，并用 MySQL 5.7 回读验证微秒。仅设置 datetime cast 的输出格式不足以保证落库精度。比较统一使用 UTC，结算日期沿用现有结算时区。核验现有收益唯一约束覆盖订单和结算日。

## 3. 文件与代码职责

| 操作 | 路径 | 职责 |
| --- | --- | --- |
| 新增 | `database/migrations/<timestamp>_add_freeze_fields_to_positions_table.php`、`<timestamp>_create_position_freeze_logs_table.php`、`<timestamp>_create_settlement_batches_table.php`（按需） | 建列、建表、建索引及回滚。 |
| 修改 | `database/sql/mvp_schema.sql` | 同步表结构。 |
| 新增 | `app/Modules/Position/Models/PositionFreezeLog.php`、`app/Modules/Position/Services/ManagePositionFreezeService.php` | 审计模型、冻结与解冻事务。 |
| 修改 | `app/Modules/Position/Models/Position.php`、`app/Modules/Position/Services/PurchasePositionService.php` | 时间转换、审计关联、统一剩余时间计算。购买时写入有效到期时间。核对所有订单创建入口，包括预约转单。 |
| 修改 | `app/Policies/PositionPolicy.php` | 管理员列表和行操作授权，保留用户所有者校验。 |
| 新增 | `app/Filament/Resources/Positions/PositionResource.php`、`Pages/ListPositions.php`、`Tables/PositionsTable.php` | 列表、订单号与用户搜索、状态筛选及行操作。 |
| 修改 | `app/Modules/Position/Services/ListUserPositionsService.php`、`app/Modules/Position/Http/Controllers/PositionOrderPageController.php` | 列表读取冻结标记，详情读取当前说明并映射页面数据。 |
| 修改 | `resources/views/orders/index.blade.php`、`resources/views/positions/show.blade.php` | 列表用短说明替换原状态文字，并显示禁止图标；详情以站内警告样式显示图标及转义后的理由。解冻后隐藏提示，无新增词条。 |
| 新增或复用 | `app/Modules/Settlement/Models/SettlementBatch.php` | 批次持久记录。 |
| 修改 | `app/Modules/Settlement/Services/DailySettlementService.php`、`ProcessMaturedPositionPrincipalReturnService.php` | 收益按批次时点核验；本金返还按当前冻结状态和顺延后的到期时间核验。 |
| 新增或扩展 | `tests/Feature/Position/PositionFreezeTest.php`、`PositionOrderPageTest.php`、`tests/Feature/Settlement/DailySettlementTest.php`、`ProcessMaturedPositionPrincipalReturnServiceTest.php` | 权限、参数、页面、收益重跑及本金返还回归。 |

### 事务执行顺序

1. **冻结**。授权和理由校验后，事务内锁订单，确认订单为 open、未冻结且未到期。到期时间优先取已有订单级值或快照。存量缺失则以 opened_at 加首次冻结时的产品周期固化。记录冻结时间、有效到期时间和审计。
2. **解冻**。锁订单并校验仍为 open 且冻结中。将本次冻结时长加到原有效到期时间，清空冻结时间并记录审计。连续次冻结逐次顺延。剩余周期由模型统一计算，冻结时用冻结开始时间作基准，运行中用当前时间。
3. **收益**。全量、按产品 ID 和按产品代码入口共用日期批次。保留候选的现有分页方式，避免按当前冻结标记过滤历史批次。单笔事务先锁订单，再读取批次时点及之前最近的审计记录，按时间、ID 降序。记录为冻结则跳过，为解冻则取该条有效到期时间。批次早于首次冻结时沿用当时未冻结口径，不能误用后来顺延后的到期时间。保持现有状态、入账幂等和返利流程，锁顺序为订单、用户余额。首次判定点之前没有成功入账的订单也可在重跑时重新判断。
4. **本金**。现有日结入口会在收益之后执行本金返还。返还服务锁订单后跳过当前冻结订单。到期统一取 current_expires_at，缺失则按仓库现有的 opened_at 加产品 cycle_days 推导。普通订单沿用现有结算日截止时间。对有冻结历史的订单，截止时间取结算日截止与实际执行时间中的较早者，防止顺延后尚未到期就返本。真实返还与冻结并发时由订单行锁决定先后。
5. **读取**。列表附加冻结标记及本次冻结的短说明，详情按订单所有者权限读取最近一次冻结理由。核对其他 open 查询，将收益估算与仍持有订单的统计按各自语义处理。执行到期或入账的路径必须识别冻结状态。

## 4. 四个开发阶段

| 阶段 | 工作内容 | 退出条件 |
| --- | --- | --- |
| 1. 数据与领域 | 核对存量 schema、购买入口、到期和结算路径；完成迁移、模型、周期固化、Policy 和冻结服务。 | 迁移可回滚；正常操作、非管理员、空理由、到期与重复操作用例通过。10 天运行 3 天再冻结 3 天，解冻后剩 7 天。 |
| 2. 结算与本金保护 | 保存批次判定时间；接入历史冻结判定和本金返还保护。 | 09:00 解冻可参加 10:00 日结；10:00 冻结中、10:01 解冻的原批次重跑不补发，覆盖首次中断未处理。两次解冻分别将到期顺延至 Day 13 与 Day 15，重跑两次冻结之间的批次时，应按该批次之前那条解冻记录中的 Day 13 判定。另验证冻结期间不返本、顺延后仍未到期不返本，以及旧订单返还时点保持原口径。 |
| 3. 后台与用户页面 | 接入 Filament 行操作与两个用户页面，补页面和授权测试。 | 列表显示禁止图标和管理员填写的短说明，详情警告框显示本次理由；陌生用户无法读取；再次冻结展示新理由；解冻后提示消失。 |
| 4. 联调与发布检查 | 执行 `php artisan test`、`npm run build`；验证 MySQL 5.7 迁移及回滚、并发、历史重跑和 SQL 基线。 | 先完成数据库迁移，再发布含结算保护和后台入口的完整功能。上线前核对历史日期的批次初始化规则，避免将过去的历史首跑误认为有可靠的原判定时间。 |

阶段 1 的服务先在测试中验证。后台入口开放前必须完成阶段 2，避免冻结订单仍进入旧收益或返本流程。发布后已有冻结订单时，回退前先保留审计与顺延数据并处理日结兼容，避免回退到忽略冻结标记的实现。
