# PROJECT_MAP.md — ClickUp Core Clone (Modular Monolith)

> **آخر تحديث:** 2026-12-06  
<<<<<<< Updated upstream
> **النطاق المعتمد (Locked Scope):** Hierarchy + Multi-Views (List, Kanban, Calendar, Gantt) + Assigned Comments & Proofing + Time Tracking (معزولة لكل Workspace عبر `BelongsToWorkspace`) + Unified **Tools** Domain (6 أدوات تشغيلية ومحاسبية **مشتركة عالمياً** بين جميع المستخدمين المسجلين مع تتبع `created_by`/`updated_by`).
=======
> **النطاق المعتمد (Locked Scope):** Hierarchy + Multi-Views (List, Kanban, Calendar, Gantt) + Assigned Comments & Proofing + Time Tracking + Reporting & Automation (Custom Dashboards, Workflow Automations `When -> Then`, Recurring Tasks) (معزولة لكل Workspace عبر `BelongsToWorkspace`) + Unified **Tools** Domain (7 أدوات تشغيلية ومحاسبية **مشتركة عالمياً** بين جميع المستخدمين المسجلين مع تتبع `created_by`/`updated_by`).
>>>>>>> Stashed changes

---

## 1. [TECH_STACK] — التبعيات والإصدارات المعتمدة
* **Backend Core:** PHP `8.2+ / 8.3+`, Laravel `11.x` (**Zero-Daemon Shared Hosting Ready**)
* **Database:** MySQL `8.4 LTS` / MariaDB (`utf8mb4_unicode_ci`, Row-Level Multi-Tenancy via `workspace_id`)
* **Spreadsheets Engine:** `phpoffice/phpspreadsheet 5.x` (استيراد ملفات `.xlsx/.xls/.csv` وتصدير جداول Excel RTL منسّقة متعددة الأوراق بمعادلات حية)
* **Live UI Sync Engine:** **Alpine.js Smart Delta-Polling** (`GET /lists/{list}/sync` كل `7s` مع استجابة `204 No Content` بحجم `0 bytes` عند السكون، وتوقف تلقائي عند إخفاء التبويب أو السحب `document.hidden || isDragging`) — **بدون WebSockets أو Reverb**.
* **Frontend Core:** Blade Templates, Alpine.js `3.14+`, Tailwind CSS `3.4+`
* **UI Interactive Libraries (Lazy-Loaded via Vite):**
  * `SortableJS 1.15+` (السحب والإفلات في Kanban و List View)
  * `Frappe Gantt 0.6+` (المخطط الزمني والتبعيات Dependencies)
  * `FullCalendar 6.1+` (التقويم وإعادة الجدولة بالسحب)
  * `PDF.js 4.x` (عرض ملفات PDF في المتصفح لتثبيت دبابيس المراجعة Proofing Pins)
* **Async & Logging:** `QUEUE_CONNECTION=sync` + `BROADCAST_CONNECTION=null` + **Laravel 11 Native `defer()`** (تنفيذ كتابة `ActivityLog` بعد إرسال الاستجابة بـ `0ms` حجب وبدون `queue:work`) + Monolog `BufferHandler` (Async Non-Blocking File Logging)

---

## 2. [ARCHITECTURE] — البنية المعمارية للملفات

```text
app/
├── Domains/
│   ├── Hierarchy/                  # النطاق 1: مساحات العمل والهيكلية
│   │   ├── Models/                 # Workspace, Space, Folder, TaskList, Status, CustomField
│   │   ├── Actions/                # CreateTaskListAction, ReorderHierarchyAction, AddWorkspaceMemberAction, DeleteHierarchyItemAction
│   │   ├── Events/                 # HierarchyUpdatedEvent (Domain Event)
│   │   ├── Policies/               # WorkspaceMemberPolicy (Admin/Owner hierarchy & members + Owner protection)
│   │   └── Controllers/            # SpaceController, FolderController, TaskListController, StatusController, CustomFieldController, WorkspaceMemberController
│   ├── Tasks/                      # النطاق 2: المهام وطرق العرض الأربع
│   │   ├── Models/                 # Task, CustomFieldValue, TaskDependency
│   │   ├── Actions/                # CreateTaskAction, MoveTaskStatusAction, UpdateTaskDatesAction, ReorderTasksAction
│   │   ├── Services/               # TaskDependencyGuard (BFS circular-loop guard + 409 blocked-status guard)
│   │   ├── Exceptions/             # BlockedTaskTransitionException (409 Conflict JSON renderer)
│   │   ├── Events/                 # TaskCreatedEvent, TaskUpdatedEvent, TaskMovedEvent (Domain Events)
│   │   └── Controllers/            # TaskController, ListViewDataController (projection + delta sync)
│   ├── Collaboration/              # النطاق 3: التعليقات المسندة والمراجعة البصرية
│   │   ├── Models/                 # Attachment, TaskComment
│   │   ├── Actions/                # StoreCommentAction, UpdateCommentAction, ResolveCommentAction, UploadAttachmentAction
│   │   ├── Events/                 # CommentAddedEvent, CommentUpdatedEvent, CommentResolvedEvent
│   │   └── Controllers/            # CommentController, AttachmentController
│   ├── TimeTracking/               # النطاق 4: تتبع الوقت على مستوى المهمة
│   │   ├── Models/                 # TimeEntry
│   │   ├── Actions/                # StartTimerAction, StopTimerAction, StoreManualTimeAction, UpdateTimeEntryAction
│   │   ├── Policies/               # TimeEntryPolicy (Author or Admin/Owner ownership)
│   │   ├── Events/                 # TimerStateChangedEvent
│   │   └── Controllers/            # TimeEntryController
<<<<<<< Updated upstream
│   └── Tools/                      # النطاق 5: مركز الأدوات المشترك عالمياً (Global Financial & Retail Ops — auth only)
│       ├── Traits/                 # TracksToolAuthor (auto created_by / updated_by attribution)
│       ├── Models/                 # ToolBranch, ToolDevice, ToolCashierUser, ToolTransaction, ToolCashierInput, ToolCashierAudit, ToolAccountingEntry, ToolMetric, ToolBranchMetric (Global — NO BelongsToWorkspace)
│       ├── Actions/                # GenerateAccountingEntriesAction, SeedWorkspaceToolsDefaultsAction, ImportBeetJsonSnapshotAction
│       ├── Services/               # SpreadsheetService (PhpSpreadsheet import/RTL Excel exports), ToolsViewContext
│       └── Controllers/            # ToolsHubController, CashierInputController, TransactionImportController, BalanceAuditController, AccountingExportController, BranchDirectoryController, BranchMetricController
=======
│   ├── Tools/                      # النطاق 5: مركز الأدوات المشترك عالمياً (Global Financial & Retail Ops — auth only)
│   │   ├── Traits/                 # TracksToolAuthor (auto created_by / updated_by attribution)
│   │   ├── Models/                 # ToolBranch, ToolDevice, ToolCashierUser, ToolTransaction, ToolCashierInput, ToolCashierAudit, ToolAccountingEntry, ToolMetric, ToolBranchMetric (Global — NO BelongsToWorkspace)
│   │   ├── Actions/                # GenerateAccountingEntriesAction, SeedWorkspaceToolsDefaultsAction, ImportBeetJsonSnapshotAction, AlRajhiBankStatementParser, ExportBankCommissionAction, BankReconciliationParser, BankReconciliationAction, ExportBankReconciliationAction
│   │   ├── Services/               # SpreadsheetService (PhpSpreadsheet import/RTL Excel exports), ToolsViewContext
│   │   └── Controllers/            # ToolsHubController, CashierInputController, TransactionImportController, BalanceAuditController, AccountingExportController, BranchDirectoryController, BranchMetricController, BankReconciliationController
│   ├── Reporting/                  # النطاق 6: لوحات التقارير والرسوم البيانية المخصصة (BelongsToWorkspace)
│   │   ├── Models/                 # Dashboard, DashboardWidget
│   │   ├── Services/               # DashboardAggregationService (aggregated SQL KPIs & charts without N+1)
│   │   └── Controllers/            # DashboardController, DashboardWidgetController
│   └── Automation/                 # النطاق 7: الأتمتة والمهام المتكررة (BelongsToWorkspace — Zero Daemon)
│       ├── Models/                 # Automation, TaskRecurrence
│       ├── Services/               # AutomationEngineService ($isAutomating loop guard + immutable event snapshot)
│       ├── Observers/              # TaskObserver (task_created, status_changed)
│       ├── Actions/                # CloneRecurringTaskAction (atomic template clone + schedule advance)
│       ├── Console/                # ProcessRecurringTasksCommand (`php artisan tasks:process-recurring`)
│       └── Controllers/            # AutomationController, TaskRecurrenceController
>>>>>>> Stashed changes
├── Http/
│   ├── Controllers/                # AuthController, WorkspaceController, AppController
│   └── Middleware/                 # EnsureMaintenanceAccess, EnsureWorkspaceAccess, SecurityHeaders
├── Logging/
│   └── BufferedFileLogger.php      # Monolog BufferHandler (Async Non-Blocking File Logging)
└── Shared/
    ├── Controllers/                # ActivityLogController (Workspace feed + Task activity JSON)
    ├── Models/                     # ActivityLog (BelongsToWorkspace)
    ├── Support/                    # ActivityRecorder (Post-response persistence via Laravel 11 defer()), MaintenanceAccessGate
    └── Traits/                     # BelongsToWorkspace, LogsActivity

resources/
├── js/
│   ├── app.js                      # Lean Alpine.js entry (~55.5 kB, zero WebSocket vendor chunk)
│   ├── support/                    # activityFormatter.js
│   ├── components/                 # listWorkspaceComponent (7s Smart Delta-Polling), workspaceMembersComponent, workspaceActivityComponent, toolsShellComponent
│   └── views/                      # Lazy-loaded calendarView, ganttView, proofingViewer
└── views/
    ├── components/ui/              # button, badge, status-icon, shell-sidebar (incl. collapsible Tools nav), shell-topbar
    ├── layouts/app.blade.php       # Main Design Shell (Collapsible Sidebar + Top Utility Bar + Quick Search ⌘K)
    ├── auth/                       # login.blade.php, register.blade.php
    ├── errors/                     # maintenance-restricted.blade.php (HTTP 503 Restricted Maintenance View)
    ├── hierarchy/members/          # index.blade.php (Workspace User & Role Management)
    ├── shared/activity/            # index.blade.php (Workspace Activity Log Timeline)
<<<<<<< Updated upstream
    ├── tools/                      # layout, index, cashier-inputs, transaction-import, balance-audits, accounting-exports, branch-directory, branch-metrics
    └── app/                        # workspace.blade.php + partials (views/{list,board,calendar,gantt}, views.blade.php, task-modal, proofing-lightbox, hierarchy-modals, dependency-warning-modal)
=======
    ├── tools/                      # layout, index, cashier-inputs, transaction-import, balance-audits, accounting-exports, branch-directory, branch-metrics, bank-reconciliation
    └── app/                        # workspace.blade.php + partials (views/{list,board,calendar,gantt}, views.blade.php, task-modal [incl. Repeat picker], proofing-lightbox, hierarchy-modals [incl. When->Then builder], dependency-warning-modal)
>>>>>>> Stashed changes
```

---

## 3. [DATABASE_SCHEMA] — هيكلية قاعدة البيانات الكاملة (MySQL 8.4)

### أ- نطاق الهيكلية (Hierarchy & Custom Structure)
1. **`workspaces`**: `id`, `name`, `slug` (unique), `owner_id` (FK -> users), `timestamps`.
2. **`workspace_user`**: `id`, `workspace_id` (FK), `user_id` (FK), `role` (`admin` | `member` | `guest`), `timestamps`. *(Unique: `workspace_id, user_id`)*.
3. **`spaces`**: `id`, `workspace_id` (FK), `name`, `color` (hex), `icon`, `order`, `timestamps`. *(Index: `workspace_id, order`)*.
4. **`folders`**: `id`, `workspace_id` (FK), `space_id` (FK), `name`, `order`, `timestamps`. *(Index: `space_id, order`)*.
5. **`task_lists`**: `id`, `workspace_id` (FK), `space_id` (FK), `folder_id` (FK nullable), `name`, `order`, `timestamps`. *(Index: `space_id, folder_id, order`)*.
6. **`statuses`**: `id`, `workspace_id` (FK), `task_list_id` (FK), `name`, `color`, `type` (`open` | `in_progress` | `closed`), `order`, `timestamps`. *(مُعرّفة على مستوى List فقط)*.
7. **`custom_fields`**: `id`, `workspace_id` (FK), `task_list_id` (FK), `name`, `type` (`text` | `number` | `dropdown` | `date` | `currency`), `options` (JSON nullable), `order`, `timestamps`. *(مُعرّفة على مستوى List فقط)*.

### ب- نطاق المهام (Tasks & Dependencies)
8. **`tasks`**:
   * `id`, `workspace_id` (FK), `task_list_id` (FK)
   * `parent_id` (FK -> tasks nullable) — **قاعدة صارمة: مستوى فرعي واحد فقط (لا يُسمح لمهمة فرعية بأن تكون أباً)**.
   * `status_id` (FK -> statuses)
   * `title`, `description` (longText nullable)
   * `priority` (`urgent` | `high` | `normal` | `low` nullable)
   * `start_date` (datetime nullable), `due_date` (datetime nullable)
   * `order` (unsignedInteger), `created_by` (FK -> users), `timestamps`.
9. **`task_assignees`**: `task_id` (FK), `user_id` (FK). *(Primary: `task_id, user_id`)*.
10. **`custom_field_values`**: `id`, `workspace_id` (FK), `task_id` (FK), `custom_field_id` (FK), `value` (text nullable), `timestamps`. *(Unique: `task_id, custom_field_id`)*.
11. **`task_dependencies`**: `id`, `workspace_id` (FK), `task_id` (FK), `depends_on_task_id` (FK), `type` (`blocking` | `waiting_on`), `timestamps`.

### ج- نطاق التعاون والمراجعة (Collaboration & Proofing)
12. **`attachments`**: `id`, `workspace_id` (FK), `task_id` (FK), `user_id` (FK), `file_path`, `file_name`, `mime_type`, `file_size`, `timestamps`.
13. **`task_comments`**:
    * `id`, `workspace_id` (FK), `task_id` (FK), `user_id` (FK)
    * `assigned_to` (FK -> users nullable) — لتفعيل **Assigned Comments**.
    * `is_resolved` (boolean default `false`), `resolved_by` (FK -> users nullable), `resolved_at` (timestamp nullable)
    * `body` (text), `edited_at` (timestamp nullable)
    * `attachment_id` (FK -> attachments nullable) — لتفعيل **Proofing**.
    * `pin_x` (decimal 5,2 nullable) — إحداثي أفقي كنسبة مئوية `0.00` إلى `100.00`.
    * `pin_y` (decimal 5,2 nullable) — إحداثي رأسي كنسبة مئوية `0.00` إلى `100.00`.
    * `page_number` (unsignedInteger nullable) — رقم الصفحة في حالة ملفات PDF.
    * `timestamps`.

### د- نطاق تتبع الوقت (Time Tracking)
14. **`time_entries`**:
    * `id`, `workspace_id` (FK), `task_id` (FK), `user_id` (FK)
    * `started_at` (timestamp)
    * `ended_at` (timestamp nullable) — إذا كان `NULL` فالمؤقت يعمل حالياً.
    * `duration_seconds` (unsignedInteger default `0`)
    * `description` (string nullable)
    * `is_billable` (boolean default `false`)
    * `timestamps`.

### هـ- نطاق سجل النشاطات المشترك (Shared Audit Trail)
15. **`activity_logs`**:
    * `id`, `workspace_id` (FK nullable nullOnDelete — `NULL` لعمليات نطاق الأدوات المشترك عالمياً), `user_id` (FK nullable nullOnDelete)
    * `subject_type` (`Task` | `Space` | `Folder` | `TaskList` | `Comment` | `Attachment` | `TimeEntry` | `WorkspaceMember` | `ToolBranch` | `ToolCashierInput` | `ToolTransaction` | `ToolCashierAudit` | `ToolAccountingEntry` | `ToolBranchMetric`), `subject_id` (unsignedBigInteger), `subject_title` (string snapshot)
    * `event` (`created`, `status_changed`, `priority_changed`, `due_date_changed`, `assigned`, `unassigned`, `comment_added`, `proofing_pin_added`, `comment_resolved`, `comment_reopened`, `attachment_added`, `timer_started`, `timer_stopped`, `manual_time_logged`, `member_added`, `member_role_updated`, `member_removed`, `deleted`, `tool_seeded`, `tool_imported`, `tool_exported`)
    * `properties` (JSON nullable — `{"old": ..., "new": ...}`), `created_at` (timestamp). *(Indexes: `workspace_id, created_at`; `workspace_id, subject_type, subject_id`; `workspace_id, user_id, event`)*.

### و- نطاق الأدوات الموحّد (`Tools` Domain — مشترك عالمياً لجميع المستخدمين + تتبع `created_by` / `updated_by`)
16. **`tool_branches`**: `id`, `workspace_id` (nullable), `name`, `acc_number`, `cost_center`, `created_by` (FK nullable), `updated_by` (FK nullable), `timestamps`.
17. **`tool_devices`**: `id`, `workspace_id` (nullable), `branch_id` (FK -> tool_branches), `device_number` (unique globally), `created_by`, `updated_by`, `timestamps`.
18. **`tool_cashier_users`**: `id`, `workspace_id` (nullable), `branch_id` (FK -> tool_branches), `external_user_id` (unique globally), `cashier_number`, `created_by`, `updated_by`, `timestamps`.
19. **`tool_transactions`**: `id`, `workspace_id` (nullable), `branch_id` (FK), `device_id` (FK), `amount` (decimal 12,2), `transaction_date` (date), `created_by`, `updated_by`, `timestamps`.
20. **`tool_cashier_inputs`**: `id`, `workspace_id` (nullable), `branch_id` (FK), `cashier_number`, `cash_value`, `sales_return`, `network_value`, `bond_number`, `input_date` (date), `created_by`, `updated_by`, `timestamps`.
21. **`tool_cashier_audits`**: `id`, `workspace_id` (nullable), `branch_id` (FK), `external_user_id` (nullable), `cashier_number`, `balance`, `audit_date` (date), `created_by`, `updated_by`, `timestamps`.
22. **`tool_accounting_entries`**: `id`, `workspace_id` (nullable), `entry_type` (`network` | `cash`), `account_number`, `analytical_account`, `cost_center`, `debit_local`, `credit_local`, `currency`, `description`, `due_date`, `created_by`, `updated_by`, `timestamps`.
23. **`tool_metrics`**: `id`, `workspace_id` (nullable), `key` (unique globally), `name`, `category`, `order`, `created_by`, `updated_by`, `timestamps`.
24. **`tool_branch_metrics`**: `id`, `workspace_id` (nullable), `branch_id` (FK), `metric_id` (FK), `value` (decimal 14,2), `metric_date` (date), `created_by`, `updated_by`, `timestamps`. *(Unique: `branch_id, metric_id, metric_date`)*.

---

## 4. [SYSTEM_FLOW] — التدفق المنطقي وقواعد العمل (Business Rules)

1. **Multi-Tenancy Isolation:**
   * يمر كل طلب محمي عبر `EnsureWorkspaceAccess` للتحقق من عضوية المستخدم وتعيين `session('current_workspace_id')`.
   * يقوم Trait `BelongsToWorkspace` بحقن `WHERE workspace_id = ?` تلقائياً في كل استعلام وملء `workspace_id` عند الإنشاء.
2. **Single Source of Truth للـ Views الأربع:**
   * مسار موحد `GET /lists/{list}/projection` يرجع كائن JSON يحتوي على: `statuses`، `custom_fields`، `tasks` (شاملة `subtasks`, `assignees`, `custom_field_values`, `dependencies`, `unresolved_comments_count`, `total_tracked_seconds`).
   * مكون **Alpine.js** الرئيسي (`listWorkspaceComponent`) يدير الحالة محلياً ويبدّل العرض بين `list` | `board` | `calendar` | `gantt` بدون إعادة تحميل الصفحة.
3. **قواعد Subtasks (1-Level Depth):**
   * عند إنشاء مهمة فرعية، يتحقق الـ Request Validation من أن `parent_id` يعود لمهمة `parent_id === null` وفي نفس الـ `task_list_id`.
4. **قواعد Proofing & Assigned Comments:**
   * أي تعليق يحتوي على `assigned_to` يظهر في شريط "Unresolved Comments" أعلى المهمة حتى يتم استدعاء `PATCH /comments/{comment}/resolve`.
   * عند النقر على صورة أو صفحة PDF في عارض المرفقات، يحسب Alpine.js النسبة المئوية لموضع النقر ويرسلها كـ `(pin_x, pin_y, page_number)` مع `attachment_id`.
5. **قواعد Time Tracking:**
   * **قاعدة المؤقت الوحيد (Single Active Timer):** عند استدعاء `POST /tasks/{task}/timer/start`، يقوم `StartTimerAction` داخل Transaction بالبحث عن أي سجل `time_entries` للمستخدم الحالي حيث `ended_at IS NULL`، ويغلقه فوراً بحساب `duration_seconds = now()->diffInSeconds(started_at)` قبل فتح المؤقت الجديد.
   * عرض الوقت يتم داخل نافذة المهمة فقط (قائمة السجلات + المجموع الكلي للمهمة).
6. **Shared-Hosting Smart Delta-Polling & Post-Response `defer()`:**
   * مزامنة الواجهة الحية تتم عبر مسار `GET /lists/{list}/sync?since={iso}&hash={state_hash}` كل `7` ثوانٍ داخل `listWorkspaceComponent.js` مع حارس الرؤية والسحب (`document.hidden || isDragging`) ومزامنة فورية عند عودة التبويب (`visibilitychange`).
   * عند عدم وجود تغييرات، يرجع الخادم `204 No Content` (`0 bytes`)، وعند حدوث تغييرات يرجع `updated_tasks` المتغيرة فقط مع `existing_task_ids` ليتم دمجها موضعياً دون إغلاق النوافذ أو مسح الحقول المفتوحة أو تصفير المؤقت الحي.
   * تسجيل النشاطات (`LogsActivity` → `ActivityRecorder`) يلتقط القيم الأولية ويؤجل الكتابة إلى ما بعد إرسال الاستجابة باستخدام `Illuminate\Support\defer()` (`0ms` حجب وبدون `queue:work`).

---

## 5. [API_ENDPOINTS] — خريطة المسارات الأساسية (AJAX / JSON)

| Method | Endpoint | الوظيفة |
| :--- | :--- | :--- |
| `GET` | `/lists/{list}/projection` | جلب بيانات القائمة الكاملة (Tasks, Subtasks, Statuses, Fields) + `server_timestamp` و`state_hash` للـ 4 Views |
| `GET` | `/lists/{list}/sync` | مزامنة ذكية بالفروقات (`204 No Content` عند السكون، أو `updated_tasks` و`existing_task_ids` فقط عند التغيير) |
| `POST` | `/lists/{list}/tasks` | إنشاء مهمة رئيسية أو فرعية (`parent_id`) |
| `PATCH` | `/tasks/{task}` | تعديل خصائص المهمة (العنوان، الوصف، الأولوية، التواريخ، الحقول المخصصة) |
| `PATCH` | `/tasks/{task}/move` | تغيير الحالة (`status_id`) والترتيب (`order`) عند السحب في Kanban/List |
| `POST` | `/tasks/{task}/dependencies` | ربط مهمة بأخرى (`blocking` / `waiting_on`) لعرض Gantt |
| `POST` | `/tasks/{task}/attachments` | رفع مرفق (صورة / PDF / ملف) |
| `POST` | `/tasks/{task}/comments` | إضافة تعليق عادي أو مُسند (`assigned_to`) أو دبوس مراجعة (`pin_x, pin_y`) |
| `PATCH` | `/comments/{comment}` | تعديل نص التعليق (المؤلف الأصلي فقط) وتعيين `edited_at` |
| `PATCH` | `/comments/{comment}/resolve` | إغلاق أو إعادة فتح تعليق مُسند |
| `POST` | `/tasks/{task}/timer/start` | بدء مؤقت حي وإيقاف أي مؤقت نشط آخر للمستخدم |
| `POST` | `/tasks/{task}/timer/stop` | إيقاف المؤقت النشط وحساب المدة |
| `POST` | `/tasks/{task}/time-entries` | إضافة سجل وقت يدوي (`hours/minutes/date` أو `started_at/ended_at`) وإرجاع `total_seconds` |
| `PATCH` | `/time-entries/{timeEntry}` | تعديل سجل وقت مكتمل (لصاحبه أو Admin/Owner فقط) |
| `DELETE` | `/time-entries/{timeEntry}` | حذف سجل وقت مكتمل (لصاحبه أو Admin/Owner فقط) وإرجاع `total_seconds` المحدّث |
| `GET` | `/workspace/members` | عرض واجهة إدارة أعضاء وأدوار مساحة العمل (Admin / Owner فقط) |
| `POST` | `/workspace/members` | إضافة عضو ذكية بالبريد الإلكتروني (ربط موجود أو إنشاء مستخدم جديد وإرسال دعوة) |
| `PATCH` | `/workspace/members/{user}/role` | تحديث دور العضو (`admin` / `member` / `guest`) مع حماية `owner_id` |
| `DELETE` | `/workspace/members/{user}` | إزالة العضو من مساحة العمل وإلغاء إسناده من المهام المفتوحة فيها |
| `GET` | `/workspace/activity` | عرض سجل نشاطات مساحة العمل المقسم بصفحات مع الفلترة (Admin / Member) |
| `GET` | `/tasks/{task}/activity` | جلب الخط الزمني لنشاطات مهمة محددة داخل نافذة تفاصيل المهمة |
| `GET` | `/tools` | مركز الأدوات الموحّد (Tools Hub) + زر تهيئة البيانات الافتراضية (`POST /tools/seed-defaults`) |
| `GET/POST/PATCH/DELETE` | `/tools/cashier-inputs` | إدخال يومي جماعي وتعديل وحذف مبيعات الكاشيرات (`cash`, `network`, `return`, `bond`) |
| `GET/POST/DELETE` | `/tools/transaction-import` (+ `/preview`, `/export-commissions`, `/map-device`) | تحليل واستيراد كشف حساب مصرف الراجحي الخام (`.xls/.xlsx`) بأول 8 أرقام للجهاز ومنع التكرار + ربط سريع لمركز التكلفة + تصدير قيد عمولات البنك لأونكس (22 عموداً متوازناً) مع دعم CSV القديم |
| `GET/POST/PATCH/DELETE` | `/tools/balance-audits` | استيراد أرصدة الصناديق من Excel وإدارة سجلات جرد الكاشيرات |
| `GET/POST` | `/tools/accounting-exports` | توليد ومعاينة قيود الشبكة والكاش ERP (22 عموداً) وتصدير Excel للقيود وجرد الصناديق (`?export=...`) |
| `GET/POST/PATCH/DELETE` | `/tools/branch-directory` | إدارة الفروع وأجهزة نقاط البيع (`devices`) وربط أرقام الكاشيرات (`cashier-users`) |
| `GET/POST/DELETE` | `/tools/branch-metrics` | إدخال يومي لمؤشرات أداء الفروع وإدارة المقاييس وتصدير تقارير Excel مفلترة بالتاريخ |
<<<<<<< Updated upstream
=======
| `GET/POST` | `/tools/bank-reconciliation` (+ `/analyze`, `/export-statement`, `/export-onyx`) | مذكرة التسوية البنكية الذكية (4-Pass CPA Engine) بين كشف أونكس ERP وكشف مصرف الراجحي (الشهري واليومي) + الربط اليدوي التفاعلي + تصدير مذكرة التسوية (7 أوراق Excel) وتصدير قيود التسوية لأونكس (22 عموداً) |
| `GET/POST` | `/dashboards` | عرض وإدارة لوحات التقارير المخصصة (`Custom Dashboards`) معزولة لكل مساحة عمل |
| `GET/PATCH/DELETE` | `/dashboards/{dashboard}` | جلب بيانات الودجات المجمّعة وإعادة تسمية أو حذف لوحة تقارير |
| `POST/PATCH/DELETE` | `/dashboards/{dashboard}/widgets` & `/dashboard-widgets/{widget}` | إضافة وتعديل وترتيب (`.../reorder`) وحذف ودجات `Chart.js` وKPI (`status`, `overdue`, `workload`, `time`, `budget`) |
| `GET/POST` | `/lists/{list}/automations` | جلب وإنشاء قواعد الأتمتة (`When -> If -> Then`) على مستوى القائمة أو مساحة العمل |
| `PATCH/DELETE` | `/automations/{automation}` | تفعيل/إيقاف (`is_active`) أو تعديل أو حذف قاعدة أتمتة |
| `PUT/DELETE` | `/tasks/{task}/recurrence` | إعداد أو إزالة جدول تكرار المهمة (`Daily` / `Weekly` / `Monthly` + أيام الأسبوع + تاريخ التشغيل القادم) |
>>>>>>> Stashed changes

---

## 6. [ORPHANS & PENDING] — سجل التتبع وحالة التنفيذ

*(فارغ — تم إتمام جميع مراحل التصميم من `design.pdf` (Steps 1–3) وترحيل نطاق `Tools` بالكامل والتحقق منه دون أي عناصر يتيمة أو معلقة)*

---

## 7. [DELIVERY_LOG] — المراحل المكتملة والمُتحقق منها

<<<<<<< Updated upstream
- [x] **Restricted Maintenance Access Gate (Email Allowlist):** إضافة بوابة صيانة مركزية `MaintenanceAccessGate` في الطبقة المشتركة `app/Shared/Support/` وإعداد `config('app.maintenance_access')` (`APP_RESTRICTED_MAINTENANCE=true` افتراضياً و`APP_MAINTENANCE_ALLOWED_EMAILS=admin@clickup.local,sedek068@gmail.com,sara@gmail.com`) + Middleware `EnsureMaintenanceAccess` (مُسجل كـ `maintenance.access` قبل `EnsureWorkspaceAccess` على جميع المسارات المحمية مع إبقاء `POST /logout` متاحاً لتبديل الحساب) + حماية `AuthController::login()` و`AuthController::register()` مع توحيد حالة أحرف البريد الإلكتروني + واجهة `resources/views/errors/maintenance-restricted.blade.php` (`HTTP 503` — **"الموقع تحت الصيانة"**) واستجابة JSON `503` لطلبات AJAX + تسجيل تحذير منظم (`Log::warning`) + التحقق بـ TDD في `MaintenanceAccessGateTest` (52/52 اختبار مُنفّذ ناجح — 708 assertion + بناء Vite بـ `app.js` حجم `58.46 kB`).
=======
- [x] **CPA Bank Reconciliation Tool (`/tools/bank-reconciliation` — `Tools` Domain, Global Shared):** بناء أداة التسوية البنكية الكاملة بين دفتر أستاذ أونكس ERP (`سيستم`) وكشف حساب مصرف الراجحي (الشهري Format B واليومي Format A) بدون عزل `workspace_id` + بناء `BankReconciliationParser` (كشف ترويسة أونكس الديناميكي واستخراج `الرصيد الإفتتاحي` و`إجمالي الرصيد عليكم` وتجاهل `إجمالي العمليات` + إعادة استخدام `AlRajhiBankStatementParser` لاستخراج جميع الإيداعات والمسحوبات والرصيد الافتتاحي ورصيد الإغلاق وأول 8 أرقام للجهاز ومراكز التكلفة و`106` للرسوم الأربعة) + بناء محرك المطابقة الحتمي `BankReconciliationAction` بأربع مراحل مفصولة بين التدفقات الداخلة والخارجة (Pass 1 مطابقة تامة FIFO في نفس اليوم، Pass 2 فارق تسوية `±3 أيام` بأولوية أقرب يوم، Pass 3 مطابقة مجمّعة Many-to-One `Batch ±1 يوم` ببحث subset-sum محدود وسريع للاستضافة المشتركة، Pass 4 تصنيف الفروقات المحاسبية الخمسة + إثبات التوازن الرسمي من الجانبين Side A vs Side B وفحص فرق الرصيد الافتتاحي) + بناء `ExportBankReconciliationAction` (ملف Excel RTL من 7 أوراق بمعادلات حية شاملة المذكرة الرسمية والـ 5 تصنيفات وسجل الحركات المطابقة) وإعادة استخدام `ExportBankCommissionAction` بـ DRY لتصدير قيود تسوية العمولات والرسوم بصيغة أونكس (22 عموداً متوازناً) + بناء `BankReconciliationController` وواجهة `resources/views/tools/bank-reconciliation.blade.php` المتجاوبة مع الربط اليدوي التفاعلي وفك الربط وإعادة الحساب اللحظي في Alpine.js وتحويل البنود لمهام + التحقق بـ TDD في `BankReconciliationToolTest` (69/69 اختبار مُنفّذ ناجح — 1051 assertion + بناء Vite بـ `app.js` حجم `76.39 kB`).

- [x] **Al Rajhi Dual-Format Bank Statement Parser & Onyx ERP Commission/Fees Export (`Tools` Domain — Global Shared):** بناء `AlRajhiBankStatementParser` بكشف تلقائي لتنسيقي مصرف الراجحي (**Format A اليومي `.xls`**: `ملاحظات` + `التفاصيل`، و**Format B الشهري `.xlsx`**: عمودان متجاوران `تفاصيل العملية` للنوع والملاحظات مع تواريخ `d/m/Y` و`Y-m-d` والتواريخ الرقمية في Excel) + استخراج **أول 8 أرقام فقط** للجهاز عبر `/Term\s+(\d{8})/i` والبديل `/\b(\d{8})\d{8}\b/` لتسويات MasterCard + تصنيف 3 أنواع إيداعات (`نقاط بيع - دائنة التاجر`, `عمليات التجار`, `Merchant Payment MasterCard`) وحفظها في `tool_transactions` مع منع التكرار المجمّع بدون N+1 + تصنيف عمولات POS (`نقاط بيع - مدين التاجر`) بمركز تكلفة الجهاز من `tool_devices → tool_branches` + تصنيف أنواع الرسوم الأربعة المعتمدة (`رسوم حوالة سريع`, `رسوم حوالة فورية صادرة`, `رسوم نقاط البيع الشهري`, `رسوم رواتب الشركات مداد`) بمركز تكلفة `106` مباشرةً وتجميعها بـ `bank_fees_by_type` + بناء `ExportBankCommissionAction` (22 عموداً متوازناً بـ DRY عبر `SpreadsheetService::ONYX_JOURNAL_HEADERS` و`streamXlsx()` مع حارس توازن `SUM(مدين محلي) === SUM(دائن محلي)` لكل تاريخ) + تحديث `TransactionImportController` و`resources/views/tools/transaction-import.blade.php` لعرض التنسيق المكتشف ونطاق التاريخ والتفاصيل المجمّعة ومودال الربط السريع + التحقق بـ TDD في `AlRajhiBankStatementImportTest` (64/64 اختبار مُنفّذ ناجح — 959 assertion + بناء Vite بـ `app.js` حجم `76.39 kB`).

- [x] **Reporting & Automation — Step 3 (Custom Dashboards `Chart.js 4.x`, `When -> Then` Rule Builder & Task Recurrence UI):** تثبيت `chart.js` وتقسيمها كسولاً في `vite.config.js` (`vendor-charts` + `dashboardCharts.js` للحفاظ على `app.js` بحجم `76.39 kB` < `200 kB`) + بناء `DashboardAggregationService` (تجميع SQL مجمّع بدون N+1 وعزل صارم للـ 5 أنواع Widgets مع نطاق Workspace/Space/List وDate Range والحقول الرقمية/المالية) + `DashboardController` و`DashboardWidgetController` (`/dashboards*` + إعادة الترتيب بالسحب والأزرار وحماية دور `guest` بـ `403`) + واجهة `reporting/dashboards/index.blade.php` و`dashboardsComponent.js` ورابط `Dashboards` في الـ Sidebar + بناء `AutomationController` (`/lists/{list}/automations`, `/automations/{automation}`) وواجهة **When ➔ If ➔ Then** مع مفتاح Active/Pause داخل إعدادات القائمة + بناء `TaskRecurrenceController` (`/tasks/{task}/recurrence` مع منع التكرار على المهام الفرعية بـ `422`) وتحميل `recurrence` في `TaskController::show` ومحدد **Repeat / Recurring** (Daily/Weekly بأزرار الأيام/Monthly) داخل `task-modal.blade.php` + عرض اسم `"System Automation"` وأحداث الأتمتة والتكرار في سجل النشاطات (`ActivityLogController`, `activityFormatter.js`) + التحقق بـ TDD في `ReportingDashboardsAndAutomationUiTest` (57/57 اختبار مُنفّذ ناجح — 791 assertion + بناء Vite إنتاجي نظيف بدون Regression).

- [x] **Reporting & Automation — Step 2 (Automation Engine, Observer & Recurring Tasks Cron):** بناء `AutomationEngineService` (حماية الحلقة اللانهائية `$isAutomating` + لقطة حدث ثابتة `$eventSnapshot` + شروط `from_status_id`/`to_status_id`/`priority`/`assignee_id` + إجراءات `assign_user`/`change_status`/`change_priority`/`add_comment` مع عزل صارم لكل مساحة عمل وتسجيل `Log::info/error` و`ActivityRecorder` بـ `systemActor: true` → `user_id = null` `"System Automation"`) + ربط `TaskObserver` في `AppServiceProvider` وحدث `assignee_added` في `CreateTaskAction` و`TaskController::update` وحماية `MoveTaskStatusAction` + بناء `CloneRecurringTaskAction` (`lockForUpdate()` داخل Transaction لاستنساخ المهمة والفرعيات والحقول المخصصة والمسندين وتقديم `next_run_at` دون تكرار) + تسجيل أمر `php artisan tasks:process-recurring` (`ProcessRecurringTasksCommand`) في `bootstrap/app.php` وجدولته كل دقيقة في `routes/console.php` (`withoutOverlapping`) + التحقق بـ TDD في `AutomationEngineAndRecurringTasksTest` (53/53 اختبار مُنفّذ ناجح — 720 assertion).

- [x] **Reporting & Automation — Step 1 (Migrations & Models):** إنشاء ترحيلات `2026_01_01_000012_create_reporting_tables.php` (`dashboards`, `dashboard_widgets`) و`2026_01_01_000013_create_automation_tables.php` (`automations`, `task_recurrences`) بفهارس تغطية جاهزة للاستضافة المشتركة + بناء النماذج الأربعة (`Dashboard`, `DashboardWidget`, `Automation`, `TaskRecurrence`) بعزل صارم لكل مساحة عمل عبر `BelongsToWorkspace` وتسجيل `LogsActivity` (`defer()`) وحساب `calculateNextRunAt()` للتكرار اليومي والأسبوعي والشهري (بمعالجة الأشهر القصيرة دون تجاوز) + ربط العلاقات العكسية (`Task::recurrence()`, `TaskList::automations()`) + التحقق بـ TDD في `ReportingAndAutomationSchemaTest` (49/49 اختبار مُنفّذ ناجح — 679 assertion).
>>>>>>> Stashed changes

- [x] **Task Dependencies Guard, Circular Loop Prevention & Warning Modal (`Tasks` Domain):** بناء خدمة `TaskDependencyGuard` واستثناء `BlockedTaskTransitionException` لمنع الربط الدائري العابر (`A → B → C → A` وكلا النوعين `waiting_on`/`blocking` بـ `422`) وحماية انتقال حالة المهام المحجوبة إلى `in_progress` أو `closed` في `MoveTaskStatusAction` و`TaskController::update` بإرجاع `409 Conflict` مهيكل (`blocking_tasks: [{ id, title, status_name }]`) ما لم يُمرَّر `force_override: true` + تحديث تلقائي للمهام التابعة عند تغيير حالة المهمة المانعة + إضافة `is_blocked` و`blocking_tasks_count` و`blocking_tasks` في `/projection` و`/sync` بـ `0` استعلام SQL إضافي + إضافة شارات `Waiting on X task(s)` في `List` و`Kanban` و`Task Modal` وبناء نافذة التحذير التفاعلية `dependency-warning-modal.blade.php` مع الاعتراض الفوري في `listWorkspaceComponent.js` والتراجع السلس عند الإلغاء والتجاوز المؤكد بـ `force_override: true` + التحقق بـ TDD في `TaskDependencyGuardTest` (47/47 اختبار مُنفّذ ناجح — 654 assertion + بناء Vite بـ `app.js` حجم `58.46 kB`).

- [x] **Remove Workspace Isolation from `Tools` Domain (Global Team Sharing + Author Attribution):** إزالة `BelongsToWorkspace` و`workspace_id` من جميع موديلات نطاق `Tools` التسعة واستبدالها بـ Trait `TracksToolAuthor` (`created_by`/`updated_by` + علاقات `creator`/`updater`) + ترحيل غير مدمّر (`2026_01_01_000011_make_tools_global_and_track_authors.php`) لجعل `workspace_id` قابلاً للقيمة `NULL` في جداول `tool_*` و`activity_logs` وتحويل قيود التفرد إلى عالمية (`device_number`, `external_user_id`, `key`, `branch_id+metric_id+metric_date`) + دعم `workspaceId: ?int` في `ActivityRecorder` + نقل جميع مسارات `/tools/*` إلى `middleware(['auth'])` وإزالة كافة فلاتر `workspace_id` من المتحكمات والـ Actions و`SpreadsheetService` و`BeetDbJsonSeeder` مع إبقاء `Tasks` و`Hierarchy` و`Convert to Task` معزولة بالكامل بـ `BelongsToWorkspace` + عرض شارة/أفاتار المُدخِل والمُعدِّل في واجهات `resources/views/tools/*` + التحقق بـ TDD (44/44 اختبار مُنفّذ ناجح — 607 assertion + تطبيق Migration على MySQL الحي + بناء Vite بـ `app.js` حجم `55.60 kB`).

- [x] **Hosting Readiness & Release Packaging (Shared Hosting / Hostinger / cPanel):** تفعيل `trustProxies(at: '*')` في `bootstrap/app.php` وتفعيل `Schema::defaultStringLength(191)` وإجبار HTTPS في الإنتاج داخل `AppServiceProvider` + منع تعبئة/تسريب `admin@clickup.local` في واجهة الدخول خارج بيئة `local` + تقوية `public/.htaccess` (منع dotfiles + Gzip + تخزين مؤقت `immutable` لأصول Vite) + إضافة قوالب النشر (`.env.production.example`, `deploy/shared-hosting-root.htaccess`, دليل `deploy/production-checklist.md`) + أتمتة بناء حزمة الإنتاج النظيفة (`deploy/build-release-zip.ps1` → `deploy/clickup-core-release.zip` بحزم `--no-dev` و`public/build` الجاهزة وخالية من `node_modules` و`.env` وملفات التطوير) + التحقق بـ TDD في `ProductionHardeningTest` (44/44 اختبار مُنفّذ ناجح — 592 assertion).

- [x] **Beet DB JSON Snapshot Seeder (`u260370518_beet_db.json`):** بناء `ImportBeetJsonSnapshotAction` و`Database\Seeders\BeetDbJsonSeeder` (`php artisan db:seed --class=BeetDbJsonSeeder`) لاستيراد نسخة قاعدة البيانات الإنتاجية (`15` فرعاً شاملة `توفير 22`، `47` جهازاً بعد إزالة التكرار وربط كافة المعرّفات القديمة، `29` كاشيراً، `5` مؤشرات، `12,664` حركة شبكة، `6,675` إدخال كاشير مع تنظيف `bond_number`، و`575` قيداً محاسبياً `92 cash + 483 network`) بإدراج مجمّع `250 row/chunk` داخل Transaction وبعزل صارم لكل مساحة عمل (`workspace_id`) وقابلية إعادة التشغيل دون تكرار (`Idempotent`) مع تسجيل `Log::info/warning` و`ActivityRecorder` (`defer()`) + التحقق بـ TDD في `BeetDbJsonSeederTest` (45/45 اختبار ناجح — 603 assertion).

- [x] **Remove Anjaz / Jahiziya Tool:** إزالة أداة جاهزية (Anjaz) بالكامل بدون أي آثار متبقية (`JahiziyaController`, `ToolReadinessAssessment`, `jahiziyaToolComponent.js`, `views/tools/jahiziya.blade.php`, مسارات `/tools/jahiziya*`, ومدخل الـ Sidebar) + إسقاط جدول `tool_readiness_assessments` بترحيل آمن (`2026_01_01_000010_drop_tool_readiness_assessments_table.php`) + إعادة بناء Vite (`app.js` = `55.46 kB`) والتحقق بـ TDD (42/42 اختبار ناجح — 555 assertion).

- [x] **Legacy Migration → Unified `Tools` Domain (`beet_tofer` + `anjaz/جاهزية`):** ترحيل كامل لجميع الأدوات الـ 7 داخل `app/Domains/Tools/` بعزل صارم لكل مساحة عمل (`BelongsToWorkspace` عبر 10 جداول `tool_*` في `2026_01_01_000009_create_tools_domain_tables.php`) + تثبيت `phpoffice/phpspreadsheet ^5.12` وبناء `SpreadsheetService` لاستيراد `.xlsx/.xls/.csv` وتصدير ملفات Excel RTL منسّقة (قيد ERP بـ 22 عموداً + تقرير جرد الصناديق متعدد الأوراق بمعادلات حية `=Balance-(Cash+Network+Return)` + تقرير مؤشرات الفروع) + `GenerateAccountingEntriesAction` و`SeedWorkspaceToolsDefaultsAction` (تهيئة فورية لـ 14 فرعاً و34 جهازاً بدون تكرار و29 كاشيراً و5 مؤشرات) + تحويل "جاهزية" (52 مؤشراً + 8 محاور ملاحظة + 8 بيئة + 19 مقابلة + 22 وثيقة + محرك الفجوات التلقائي) إلى مكون Alpine.js كسول التحميل (`jahiziyaToolComponent` بحجم `14.78 kB`) مع حذف استدعاء Cloudflare Worker وCDN Tailwind القديم + إضافة قسم **Tools · الأدوات** القابل للطي في الـ Sidebar وميزة **Convert to Task** القابلة لإعادة الاستخدام لدفع فروقات الصناديق وفجوات جاهزية كمهام مباشرة في أي `TaskList` عبر `POST /lists/{list}/tasks` + تسجيل العمليات عبر `ActivityRecorder` (`defer()`) + التحقق الكامل بـ TDD (42/42 اختبار ناجح — 558 assertion + `npm run build` بـ `app.js` حجم `55.68 kB` + ترحيل MySQL الحي).

- [x] **Mobile-First Responsive UI & Touch UX (`360px–768px`):** تحويل الهيكل إلى Off-Canvas Drawer (`mobileSidebarOpen` + Backdrop + إغلاق تلقائي عند اختيار القائمة) مع Sticky Mobile Header مضغوط (قائمة، عنوان القائمة، مؤقت حي، وزر `+` فوري) وتبويبات عرض أفقية قابلة للتمرير (`overflow-x-auto no-scrollbar`) + تحويل List View إلى بطاقات موبايل عالية الكثافة بأزرار مؤقت `44×44px` وحقول مخصصة قابلة للطي (`expandedMobileFields`) + تفعيل Snap-Swipe في Kanban (`snap-x snap-mandatory`, `w-[85vw] sm:w-80`) مع `SortableJS` touch delay (`delay: 150`, `delayOnTouchOnly: true`) + وضع `listWeek` الافتراضي للتقويم على الموبايل وعمود Gantt لاصق `sticky left-0 w-32` مع `touch-pan-x` + تحويل نافذة المهمة إلى Full-Screen Bottom-Sheet بـ 4 تبويبات (`Details`, `Subtasks`, `Comments`, `Time`) + تكديس عارض Proofing (`60vh/40vh`) بدعم لمس دقيق (`@touchend` + `changedTouches` + حماية ضد Pinch/Pan) + تحويل جدول الأعضاء إلى بطاقات متجاوبة ومدخلات `text-base` (`16px`) لمنع تكبير iOS Safari + التحقق بـ TDD (39/39 اختبار ناجح — 506 assertion + `npm run build` بـ `app.js` حجم `53.13 kB`).
- [x] **Shared Hosting Architecture Refactor (Zero-Daemon Mode):** إزالة `laravel/reverb` و`laravel-echo` و`pusher-js` والملفات اليتيمة (`config/reverb.php`, `routes/channels.php`, `resources/js/echo.js`, `RecordActivityJob.php`, `SafeBroadcast.php`, `supervisor-clickup.conf`) + ضبط `QUEUE_CONNECTION=sync` و`BROADCAST_CONNECTION=null` + تحويل `ActivityRecorder` / `LogsActivity` إلى `Illuminate\Support\defer()` (`0ms` حجب وبدون `queue:work`) + بناء مسار المزامنة الذكية `GET /lists/{list}/sync` (`204 No Content` عند السكون + دلتا المهام المتغيرة فقط عبر `updated_at` و`state_hash` دون أي استعلام إضافي على `projection`) + حلقة Polling كل `7s` في `listWorkspaceComponent.js` مع حارس الرؤية والسحب (`document.hidden || isDragging`) والدمج غير المعطِّل للواجهة + تبسيط `start-project.bat` و`deploy/production-checklist.md` + التحقق بـ TDD (36/36 اختبار ناجح — 471 assertion + `npm run build` بـ `app.js` حجم `50.35 kB` بدون `vendor-realtime`).

- [x] **Time Tracking Entries Full CRUD (`TimeTracking` Domain):** سياسة `TimeEntryPolicy` (السماح لصاحب السجل أو Admin/Owner فقط) + منع تعديل/حذف المؤقت الجاري (`422`) + دعم الإدخال المرن (`hours/minutes/date`, `duration_minutes`, `started_at/ended_at`, `duration_seconds`) في `StoreManualTimeAction` + `UpdateTimeEntryAction` + تحديث `TimeEntryController` (`PATCH /time-entries/{timeEntry}`, بث `TimerStateChangedEvent` وإرجاع `total_seconds`، وتسجيل `time_entry_updated` في `activity_logs`) + واجهة `+ Add Manual Time` وقائمة السجلات بالـ Avatar و`1h 30m` والتعديل المضمّن والحذف بخطوتي تأكيد داخل `task-modal.blade.php` + التحقق بـ TDD (33/33 اختبار ناجح — 437 assertion + `npm run build`).
- [x] **Hierarchy Edit/Delete & Comment Editing + Real-Time Sync:** صلاحيات `manageHierarchy` للـ Admin/Owner فقط + `DeleteHierarchyItemAction` للحذف المتسلسل الآمن داخل Transaction (`Space`, `Folder`, `TaskList` دون تعارض FK أو قوائم يتيمة) + بث `HierarchyUpdatedEvent` على `private-workspace.{id}` + `edited_at` (`2026_01_01_000008`) + `UpdateCommentAction` بملكية صارمة للمؤلف الأصلي فقط + بث `CommentUpdatedEvent` + قائمة `···` في الـ Sidebar وإعادة التسمية المضمّنة ونافذة تأكيد الحذف والانتقال الآمن لقائمة بديلة + تعديل التعليقات المضمّن وشارة `(edited)` في Task Modal وProofing Lightbox + التحقق بـ TDD (31/31 اختبار ناجح — 399 assertion + `npm run build`).
- [x] **Activity Log (Non-Blocking Audit Trail — `Shared` Layer):** جدول `activity_logs` (`2026_01_01_000007`) + `ActivityLog` + `RecordActivityJob` (`ShouldQueue` غير حاجز بـ scalar snapshots) + `ActivityRecorder` + `LogsActivity` Trait المربوط بنطاقات Hierarchy/Tasks/Collaboration/TimeTracking + `ActivityLogController` (`GET /workspace/activity`, `GET /tasks/{task}/activity`) + واجهة `resources/views/shared/activity/index.blade.php` ومكون `workspaceActivity` + تبويب `Activity` داخل Task Detail Modal + رابط `Activity` في الـ Sidebar + التحقق بـ TDD (28/28 اختبار ناجح — 348 assertion + `npm run build`).
- [x] **Performance & Production Hardening (Lazy-Loading + Security + Ops):** تقسيم حزم Vite عبر `manualChunks` والتحميل الكسول الديناميكي لـ `PDF.js` و`FullCalendar` و`Frappe Gantt` و`SortableJS` و`Echo/Pusher` (خفض حزمة البداية من `888.6 kB` إلى `35.4 kB` + `55.6 kB` Alpine بدون تحذيرات) + دمج استعلامات تجميع التعليقات وإضافة Covering Indexes (`2026_01_01_000006`) + Middleware الترويسات الأمنية (`SecurityHeaders`) + `RateLimiter` (`auth-attempts`, `workspace-mutations`, `uploads`) + مراقبة Slow Queries (>500ms) + ملفات التشغيل الإنتاجي (`deploy/supervisor-clickup.conf`, `deploy/production-checklist.md`) + التحقق بـ TDD (25/25 اختبار ناجح — 305 assertion).
- [x] **Workspace User & Role Management (`Hierarchy` Domain):** سياسة `WorkspaceMemberPolicy` (تقييد الوصول لـ Admin/Owner وحماية `owner_id`) + `AddWorkspaceMemberAction` (إضافة ذكية مع منع التكرار وإشعار تعيين كلمة المرور للمستخدمين الجدد) + `WorkspaceMemberController` (4 endpoints مع إلغاء إسناد المهام المفتوحة عند الإزالة وLogging منظم) + واجهة `resources/views/hierarchy/members/index.blade.php` ومكون `workspaceMembers` + ربط "Members & Roles" في الـ Sidebar للـ Admins/Owners فقط + التحقق بـ TDD (21/21 اختبار ناجح — 285 assertion + `npm run build`).
- [x] **UI Redesign (`design.pdf`) — Step 1:** استخراج Design Tokens بالكامل في `tailwind.config.js` + `resources/css/app.css` + بناء مكونات `<x-ui.*>` + الهيكل الرئيسي `layouts/app.blade.php` (الـ Collapsible Sidebar + Top Header مع Breadcrumbs ومؤشر المؤقت الحي + Quick Search `⌘K`) + إزالة `sidebar.blade.php` اليتيم + التحقق بـ TDD (15/15 اختبار ناجح + `npm run build`).
- [x] **UI Redesign (`design.pdf`) — Step 2:** ترقية مدير الحالة في `listWorkspaceComponent.js` + إضافة `comments_count` و`workspace_unresolved_comments_count` إلى `ListViewDataController` + بناء واجهتي **List View** (`views/list.blade.php`) و**Kanban Board View** (`views/board.blade.php`) وشريط التبويبات والفلاتر (`views.blade.php`) ومكون `<x-ui.status-icon>` + التحقق بـ TDD (16/16 اختبار ناجح — 217 assertion + `npm run build`).
- [x] **UI Redesign (`design.pdf`) — Step 3:** بناء حاويات **Calendar** (`views/calendar.blade.php` + `calendarView.js` بأشرطة Pastel والوسيلة الإيضاحية ودائرة اليوم البنفسجية) و**Gantt** (`views/gantt.blade.php` + `ganttView.js` بعمود المهام الجانبي وأشرطة الحالة وأسهم التبعيات القابلة للتبديل)، و**Task Detail Modal** المطابق للصفحة 5 (`task-modal.blade.php`: بطاقة `TIME TRACKING` الحية + `Manual time` + عمود `Assigned comments` بفلتر `Unresolved` وروابط الدبابيس)، و**Visual Proofing Lightbox** الداكن المطابق للصفحة 6 (`proofing-lightbox.blade.php`: عارض `PDF.js` مع التنقل بين الصفحات والتكبير `- 100% +` وزر `Add pin` + عمود `Pinned comments` الأبيض) + التحقق بـ TDD (17/17 اختبار ناجح — 239 assertion + `npm run build`).

- [x] **Milestone 0:** حسم النطاق وتثبيت المعمارية (`PROJECT_MAP.md`) وتهيئة Laravel 11.57 + Reverb 1.13 + Monolog `BufferHandler` + حزم الواجهة (Tailwind 3.4, Alpine.js 3.14, SortableJS 1.15, Frappe Gantt 0.6, FullCalendar 6.1, PDF.js 4.8, Laravel Echo 1.16).
- [x] **Milestone 1:** Migrations & Models لنطاق الهيكلية (`workspaces`, `workspace_user`, `spaces`, `folders`, `task_lists`, `statuses`, `custom_fields`) + `BelongsToWorkspace` + `EnsureWorkspaceAccess` + `CreateTaskListAction` + `ReorderHierarchyAction` + Controllers + اختبارات العزل.
- [x] **Milestone 2:** Migrations & Models للمهام (`tasks`, `task_assignees`, `custom_field_values`, `task_dependencies`) + قاعدة 1-Level Subtasks + Actions + `ListViewDataController` (`GET /lists/{list}/projection`) + بث Reverb (`TaskCreated`, `TaskUpdated`, `TaskMoved`) + واجهة Alpine.js لطرق العرض الأربع (List, Kanban, Calendar, Gantt).
- [x] **Milestone 3:** Migrations & Models للتعاون (`attachments`, `task_comments`) + Actions + بث Reverb (`CommentAdded`, `CommentResolved`) + شريط Unresolved Assigned Comments + عارض Proofing التفاعلي للصور و PDF (PDF.js + دبابيس الإحداثيات النسبية `pin_x, pin_y, page_number`).
- [x] **Milestone 4:** Migration & Model لتتبع الوقت (`time_entries`) + قاعدة Single Active Timer (`StartTimerAction` / `StopTimerAction` / `StoreManualTimeAction`) + بث Reverb (`TimerToggled`) + مكون المؤقت الحي وسجل الوقت اليدوي داخل نافذة المهمة.
- [x] **Verification:** 14 اختباراً تلقائياً ناجحاً (186 assertion) + بناء Vite الإنتاجي (`npm run build`) + ترحيل وزرع قاعدة البيانات (`migrate:fresh --seed`) + فحص خادم HTTP حي (`/up`, `/login`) + مراجعة خلو الكود من `TODO`/`FIXME` والأكواد اليتيمة.