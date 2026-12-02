DISTRIBUTOR CORE MODULES

Modules:
1. Account
   - account-list.php
   - account-form.php
   - account-view.php
   - api/accounts.php

2. Sales Type (Bootstrap modal-md)
   - sales-type.php
   - modals/sales-type-modal.php
   - api/sales-types.php

3. Unit (Bootstrap modal-md)
   - unit.php
   - modals/unit-modal.php
   - api/unit.php

4. Lines (Bootstrap modal-md)
   - lines.php
   - modals/line-modal.php
   - api/lines.php

5. Expense Category (Bootstrap modal-md)
   - expense-category.php
   - modals/expense-category-modal.php
   - api/expense-categories.php

6. Expenses
   - expense-list.php
   - expense-form.php
   - expense-view.php
   - api/expenses.php

Install:
1. Backup database.
2. Run database/distributor_core_modules.sql.
3. Copy files preserving folders.
4. Replace assets/css/style.css only if you want the included latest variable-based modal-size stylesheet.
5. Hard refresh browser.

This package uses Bootstrap Modal only. No AppModal/modal.js is required.
