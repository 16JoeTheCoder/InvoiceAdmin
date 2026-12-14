<?php

namespace App\Policies;

/** Users (and so the Cloudflare allow list) are managed by Super Admins only. */
class UserPolicy extends RolePolicy {}
