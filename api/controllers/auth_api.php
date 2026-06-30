<?php

    /* ============== المصادقة ============== */
    if ($method==='POST' && $path==='auth/register') {
        rate_limit_middleware('register', 5, 300); // 5 محاولات كل 5 دقائق
        $b = read_json_body();
        $fullname = trim($b['fullname'] ?? '');
        $email    = trim(strtolower($b['email'] ?? ''));
        $phone    = trim($b['phone'] ?? '');
        $password = $b['password'] ?? '';
        $role     = $b['role'] ?? 'user';
        if (!$fullname || !$email || !$password) json_response(['error'=>'البيانات الأساسية مطلوبة'], 400);
        if (strlen($password) < PASSWORD_MIN_LENGTH) json_response(['error'=>'كلمة المرور قصيرة (يجب ألا تقل عن ' . PASSWORD_MIN_LENGTH . ' أحرف)'], 400);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['error'=>'البريد غير صحيح'], 400);
        if (DB::first('SELECT id FROM users WHERE email=?', [$email])) json_response(['error'=>'البريد مسجل من قبل'], 400);
        $userRole = in_array($role, ['user','doctor','hospital'], true) ? $role : 'user';
        $status   = $userRole === 'user' ? 'active' : 'pending';
        $hash     = hash_password($password);
        $r = DB::exec(
            "INSERT INTO users (fullname,email,phone,password_hash,role,status) VALUES (?,?,?,?,?,?)",
            [$fullname, $email, $phone ?: null, $hash, $userRole, $status]
        );
        $token = sign_jwt(['id'=>(int)$r['last_id'], 'email'=>$email, 'role'=>$userRole]);
        $user = ['id'=>(int)$r['last_id'], 'fullname'=>$fullname, 'email'=>$email, 'role'=>$userRole, 'status'=>$status];
        set_logged_user($user, $token);
        log_activity((int)$r['last_id'], 'register', 'user', (int)$r['last_id'], 'تسجيل جديد');
        json_response([
            'success'=>true,
            'message'=>$status==='pending'?'تم التسجيل بنجاح، حسابك قيد المراجعة':'تم التسجيل بنجاح',
            'token'=>$token,
            'user'=>$user
        ]);
    }

    if ($method==='POST' && $path==='auth/login') {
        rate_limit_middleware('login', 5, 300); // 5 محاولات كل 5 دقائق
        $b = read_json_body();
        $email = trim(strtolower($b['email'] ?? ''));
        $password = $b['password'] ?? '';
        if (!$email || !$password) json_response(['error'=>'البريد وكلمة المرور مطلوبان'], 400);
        $u = DB::first('SELECT * FROM users WHERE email=?', [$email]);
        if (!$u) json_response(['error'=>'بيانات الدخول غير صحيحة'], 401);
        if ($u['status']==='suspended') json_response(['error'=>'حسابك موقوف، تواصل مع الإدارة'], 403);
        if (!verify_password($password, $u['password_hash'])) json_response(['error'=>'بيانات الدخول غير صحيحة'], 401);
        DB::exec('UPDATE users SET last_login=NOW() WHERE id=?', [$u['id']]);
        $token = sign_jwt(['id'=>(int)$u['id'], 'email'=>$u['email'], 'role'=>$u['role']]);
        $user = ['id'=>(int)$u['id'],'fullname'=>$u['fullname'],'email'=>$u['email'],'role'=>$u['role'],'status'=>$u['status']];
        set_logged_user($user, $token);
        log_activity((int)$u['id'], 'login', 'user', (int)$u['id'], 'تسجيل دخول');
        json_response(['success'=>true,'token'=>$token,'user'=>$user]);
    }

    if ($method==='GET' && $path==='auth/me') {
        $u = current_user();
        if (!$u) json_response(['error'=>'لا يوجد مستخدم'], 401);
        json_response(['user'=>$u]);
    }

    if ($method==='DELETE' && $path==='auth/me') {
        $u = current_user();
        if (!$u) json_response(['error'=>'يجب تسجيل الدخول'], 401);
        
        $b = read_json_body();
        $password = $b['password'] ?? '';
        if (empty($password)) {
            json_response(['error' => 'يرجى إدخال كلمة المرور لتأكيد حذف الحساب.'], 400);
        }
        
        $db_user = DB::first("SELECT password_hash FROM users WHERE id = ?", [$u['id']]);
        if (!$db_user || !verify_password($password, $db_user['password_hash'])) {
            json_response(['error' => 'كلمة المرور غير صحيحة.'], 401);
        }
        
        DB::exec("UPDATE users SET status='deleted' WHERE id=?", [$u['id']]);
        DB::exec("UPDATE doctors SET status='deleted' WHERE user_id=?", [$u['id']]);
        DB::exec("UPDATE hospitals SET status='deleted' WHERE owner_id=?", [$u['id']]);
        logout_user();
        json_response(['success'=>true, 'message'=>'تم حذف الحساب بنجاح.']);
    }

    if ($method==='POST' && $path==='auth/logout') {
        logout_user();
        json_response(['success'=>true]);
    }

