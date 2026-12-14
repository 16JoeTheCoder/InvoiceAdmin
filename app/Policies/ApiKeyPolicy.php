<?php

namespace App\Policies;

/** API keys: Super Admin only (passes in RolePolicy::before). */
class ApiKeyPolicy extends RolePolicy {}
