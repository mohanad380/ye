<?php

    /* ============== لوحة الإدارة ============== */
    function _admin_check() {
        $u = current_user();
        if (!$u || !in_array($u['role'], ['admin','super_admin'], true)) {
            json_response(['error'=>'صلاحية مطلوبة'], 403);
        }
        return $u;
    }

    /**
     * فحص CSRF للعمليات الحساسة عبر API (الجلسات فقط)
     * طلبات JWT Bearer لا تحتاج CSRF لأنها stateless
     */
    function _csrf_api_check(): void {
        $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (stripos($hdr, 'Bearer ') === 0) return; // JWT — لا يحتاج CSRF
        $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $token)) {
            json_response(['error' => 'رمز التحقق CSRF غير صالح أو منتهي الصلاحية.'], 403);
        }
    }

    /**
     * منع تصعيد الصلاحيات: يمنع المدير العادي من تعديل super_admin
     */
    function _prevent_privilege_escalation(array $actor, string $target_role_new = '', int $target_user_id = 0): void {
        if ($actor['role'] === 'super_admin') return; // المدير العام الرئيسي لا قيود عليه
        // لا يُسمح بترقية أي شخص إلى super_admin
        if ($target_role_new === 'super_admin') {
            json_response(['error' => 'لا تملك صلاحية ترقية مستخدم إلى مدير عام رئيسي.'], 403);
        }
        // لا يُسمح بتعديل حساب super_admin بواسطة admin عادي
        if ($target_user_id > 0) {
            $target = DB::first('SELECT role FROM users WHERE id=?', [$target_user_id]);
            if ($target && $target['role'] === 'super_admin') {
                json_response(['error' => 'لا تملك صلاحية تعديل حساب المدير العام الرئيسي.'], 403);
            }
        }
    }

    if ($method==='GET' && $path==='admin/stats') {
        _admin_check();
        json_response([
            'users'             => (int)DB::scalar('SELECT COUNT(*) FROM users'),
            'hospitals'         => (int)DB::scalar("SELECT COUNT(*) FROM hospitals WHERE status='active'"),
            'doctors'           => (int)DB::scalar("SELECT COUNT(*) FROM doctors WHERE status='active'"),
            'pending_hospitals' => (int)DB::scalar("SELECT COUNT(*) FROM hospitals WHERE status='pending'"),
            'pending_doctors'   => (int)DB::scalar("SELECT COUNT(*) FROM doctors WHERE status='pending'"),
            'reviews'           => (int)DB::scalar('SELECT COUNT(*) FROM reviews'),
            'appointments'      => (int)DB::scalar('SELECT COUNT(*) FROM appointments'),
        ]);
    }

    if ($method==='GET' && $path==='admin/users') {
        _admin_check();
        json_response(['data'=>DB::all('SELECT id,fullname,email,phone,role,status,last_login,created_at FROM users ORDER BY created_at DESC LIMIT 200')]);
    }
    if ($method==='PUT' && route_match('admin/users/:id', $path, $p)) {
        $actor = _admin_check();
        _csrf_api_check();
        $b = read_json_body();
        _prevent_privilege_escalation($actor, $b['role'] ?? '', (int)$p['id']);
        DB::exec('UPDATE users SET status=COALESCE(?,status), role=COALESCE(?,role) WHERE id=?',
            [$b['status'] ?? null, $b['role'] ?? null, $p['id']]);
        json_response(['success'=>true]);
    }
    if ($method==='DELETE' && route_match('admin/users/:id', $path, $p)) {
        $actor = _admin_check();
        _csrf_api_check();
        _prevent_privilege_escalation($actor, '', (int)$p['id']);
        DB::exec("UPDATE users SET status='deleted' WHERE id=?", [$p['id']]);
        json_response(['success'=>true]);
    }

    if ($method==='GET' && $path==='admin/hospitals') {
        _admin_check();
        json_response(['data'=>DB::all("
            SELECT h.*, g.name_ar as governorate_name
            FROM hospitals h LEFT JOIN governorates g ON h.governorate_id=g.id
            ORDER BY h.created_at DESC LIMIT 500
        ")]);
    }
    if ($method==='PUT' && route_match('admin/hospitals/:id/approve', $path, $p)) {
        _admin_check();
        DB::exec("UPDATE hospitals SET status='active' WHERE id=?", [$p['id']]);
        json_response(['success'=>true]);
    }
    if ($method==='DELETE' && route_match('admin/hospitals/:id', $path, $p)) {
        _admin_check();
        _csrf_api_check();
        DB::exec("UPDATE hospitals SET status='deleted' WHERE id=?", [$p['id']]);
        log_activity($_SESSION['user_id'] ?? null, 'soft_delete_hospital', 'hospitals', (int)$p['id'], 'حذف ناعم للمنشأة الطبية #' . $p['id']);
        json_response(['success'=>true]);
    }
    if ($method==='POST' && $path==='admin/hospitals') {
        _admin_check();
        $b = read_json_body();
        $r = DB::exec("
            INSERT INTO hospitals (name_ar,name_en,type,governorate_id,city_id,area,address,phone,emergency_phone,email,description,has_emergency,has_pharmacy,has_lab,beds_count,is_featured,status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'active')",
            [$b['name_ar'],$b['name_en']??null,$b['type'],$b['governorate_id'],$b['city_id']??null,$b['area']??null,
             $b['address']??null,$b['phone']??null,$b['emergency_phone']??null,$b['email']??null,$b['description']??null,
             !empty($b['has_emergency'])?1:0,!empty($b['has_pharmacy'])?1:0,!empty($b['has_lab'])?1:0,
             (int)($b['beds_count']??0),!empty($b['is_featured'])?1:0]);
        json_response(['success'=>true,'id'=>(int)$r['last_id']]);
    }
    if ($method==='PUT' && route_match('admin/hospitals/:id', $path, $p)) {
        _admin_check();
        $b = read_json_body();
        DB::exec("
            UPDATE hospitals SET name_ar=?,name_en=?,type=?,governorate_id=?,city_id=?,area=?,address=?,phone=?,emergency_phone=?,email=?,description=?,has_emergency=?,has_pharmacy=?,has_lab=?,beds_count=?,is_featured=? WHERE id=?",
            [$b['name_ar'],$b['name_en']??null,$b['type'],$b['governorate_id'],$b['city_id']??null,$b['area']??null,
             $b['address']??null,$b['phone']??null,$b['emergency_phone']??null,$b['email']??null,$b['description']??null,
             !empty($b['has_emergency'])?1:0,!empty($b['has_pharmacy'])?1:0,!empty($b['has_lab'])?1:0,
             (int)($b['beds_count']??0),!empty($b['is_featured'])?1:0,$p['id']]);
        json_response(['success'=>true]);
    }

    if ($method==='GET' && $path==='admin/doctors') {
        _admin_check();
        json_response(['data'=>DB::all("
            SELECT d.*, s.name_ar as specialty_name, h.name_ar as hospital_name, g.name_ar as governorate_name
            FROM doctors d
            LEFT JOIN specialties s ON d.specialty_id=s.id
            LEFT JOIN hospitals h ON d.hospital_id=h.id
            LEFT JOIN governorates g ON d.governorate_id=g.id
            ORDER BY d.created_at DESC LIMIT 500
        ")]);
    }
    if ($method==='PUT' && route_match('admin/doctors/:id/approve', $path, $p)) {
        _admin_check();
        DB::exec("UPDATE doctors SET status='active' WHERE id=?", [$p['id']]);
        json_response(['success'=>true]);
    }
    if ($method==='DELETE' && route_match('admin/doctors/:id', $path, $p)) {
        _admin_check();
        _csrf_api_check();
        DB::exec("UPDATE doctors SET status='deleted' WHERE id=?", [$p['id']]);
        log_activity($_SESSION['user_id'] ?? null, 'soft_delete_doctor', 'doctors', (int)$p['id'], 'حذف ناعم للطبيب #' . $p['id']);
        json_response(['success'=>true]);
    }
    if ($method==='POST' && $path==='admin/doctors') {
        _admin_check();
        $b = read_json_body();
        $r = DB::exec("
            INSERT INTO doctors (fullname_ar,fullname_en,specialty_id,hospital_id,governorate_id,city_id,degree,university,experience_years,phone,bio,consultation_fee,is_featured,status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'active')",
            [$b['fullname_ar'],$b['fullname_en']??null,$b['specialty_id'],$b['hospital_id']??null,$b['governorate_id']??null,
             $b['city_id']??null,$b['degree']??null,$b['university']??null,(int)($b['experience_years']??0),
             $b['phone']??null,$b['bio']??null,(float)($b['consultation_fee']??0),!empty($b['is_featured'])?1:0]);
        json_response(['success'=>true,'id'=>(int)$r['last_id']]);
    }
    if ($method==='PUT' && route_match('admin/doctors/:id', $path, $p)) {
        _admin_check();
        $b = read_json_body();
        DB::exec("
            UPDATE doctors SET fullname_ar=?,fullname_en=?,specialty_id=?,hospital_id=?,governorate_id=?,city_id=?,degree=?,university=?,experience_years=?,phone=?,bio=?,consultation_fee=?,is_featured=? WHERE id=?",
            [$b['fullname_ar'],$b['fullname_en']??null,$b['specialty_id'],$b['hospital_id']??null,$b['governorate_id']??null,
             $b['city_id']??null,$b['degree']??null,$b['university']??null,(int)($b['experience_years']??0),
             $b['phone']??null,$b['bio']??null,(float)($b['consultation_fee']??0),!empty($b['is_featured'])?1:0,$p['id']]);
        json_response(['success'=>true]);
    }

    if ($method==='GET' && $path==='admin/reviews') {
        _admin_check();
        json_response(['data'=>DB::all("
            SELECT r.*, u.fullname as user_name, h.name_ar as hospital_name, d.fullname_ar as doctor_name
            FROM reviews r
            LEFT JOIN users u ON r.reviewer_id=u.id
            LEFT JOIN hospitals h ON r.hospital_id=h.id
            LEFT JOIN doctors d ON r.doctor_id=d.id
            ORDER BY r.created_at DESC LIMIT 200
        ")]);
    }
    if ($method==='DELETE' && route_match('admin/reviews/:id', $path, $p)) {
        _admin_check();
        _csrf_api_check();
        DB::exec('DELETE FROM reviews WHERE id=?', [$p['id']]);
        json_response(['success'=>true]);
    }

    if ($method==='GET' && $path==='admin/appointments') {
        _admin_check();
        json_response(['data'=>DB::all("
            SELECT a.*, u.fullname as user_name, d.fullname_ar as doctor_name, h.name_ar as hospital_name
            FROM appointments a
            LEFT JOIN users u ON a.user_id=u.id
            LEFT JOIN doctors d ON a.doctor_id=d.id
            LEFT JOIN hospitals h ON a.hospital_id=h.id
            ORDER BY a.created_at DESC LIMIT 200
        ")]);
    }

    /* ============== التقارير ============== */
    if ($method==='GET' && $path==='admin/reports/top-hospitals') {
        _admin_check();
        json_response(['data'=>DB::all("
            SELECT h.id,h.name_ar,h.type,h.rating,h.reviews_count,h.views_count,g.name_ar as governorate_name
            FROM hospitals h LEFT JOIN governorates g ON h.governorate_id=g.id
            WHERE h.status='active' ORDER BY h.views_count DESC, h.rating DESC LIMIT 20
        ")]);
    }
    if ($method==='GET' && $path==='admin/reports/top-doctors') {
        _admin_check();
        json_response(['data'=>DB::all("
            SELECT d.id,d.fullname_ar,d.rating,d.reviews_count,d.views_count,d.experience_years,s.name_ar as specialty_name
            FROM doctors d LEFT JOIN specialties s ON d.specialty_id=s.id
            WHERE d.status='active' ORDER BY d.rating DESC, d.reviews_count DESC LIMIT 20
        ")]);
    }
    if ($method==='GET' && $path==='admin/reports/governorates') {
        _admin_check();
        json_response(['data'=>DB::all("
            SELECT g.id,g.name_ar,
              (SELECT COUNT(*) FROM hospitals h WHERE h.governorate_id=g.id AND h.status='active') as hospitals_count,
              (SELECT COUNT(*) FROM doctors d WHERE d.governorate_id=g.id AND d.status='active') as doctors_count
            FROM governorates g ORDER BY hospitals_count DESC, doctors_count DESC
        ")]);
    }
    if ($method==='GET' && $path==='admin/reports/specialties') {
        _admin_check();
        json_response(['data'=>DB::all("
            SELECT s.id,s.name_ar,s.icon,
              (SELECT COUNT(*) FROM doctors d WHERE d.specialty_id=s.id AND d.status='active') as doctors_count
            FROM specialties s ORDER BY doctors_count DESC
        ")]);
    }

    /* ============== التصدير CSV ============== */
    function to_csv(array $rows, array $cols): string {
        $bom = "\xEF\xBB\xBF";
        $out = $bom . implode(',', array_map(fn($c)=>'"'.$c['label'].'"', $cols)) . "\n";
        foreach ($rows as $r) {
            $out .= implode(',', array_map(function($c) use ($r) {
                $v = $r[$c['key']] ?? '';
                $v = str_replace('"', '""', (string)$v);
                return '"' . $v . '"';
            }, $cols)) . "\n";
        }
        return $out;
    }

    if ($method==='GET' && $path==='admin/export/hospitals.csv') {
        _admin_check();
        $rows = DB::all("
            SELECT h.id,h.name_ar,h.name_en,h.type,h.phone,h.emergency_phone,h.email,
                   h.area,h.address,h.rating,h.reviews_count,h.views_count,h.status,
                   g.name_ar as governorate_name, ct.name_ar as city_name, h.created_at
            FROM hospitals h
            LEFT JOIN governorates g ON h.governorate_id=g.id
            LEFT JOIN cities ct ON h.city_id=ct.id ORDER BY h.id
        ");
        $csv = to_csv($rows, [
            ['key'=>'id','label'=>'المعرف'],['key'=>'name_ar','label'=>'الاسم بالعربية'],
            ['key'=>'name_en','label'=>'Name (EN)'],['key'=>'type','label'=>'النوع'],
            ['key'=>'governorate_name','label'=>'المحافظة'],['key'=>'city_name','label'=>'المدينة'],
            ['key'=>'area','label'=>'المنطقة'],['key'=>'address','label'=>'العنوان'],
            ['key'=>'phone','label'=>'الهاتف'],['key'=>'emergency_phone','label'=>'هاتف الطوارئ'],
            ['key'=>'email','label'=>'البريد'],['key'=>'rating','label'=>'التقييم'],
            ['key'=>'reviews_count','label'=>'عدد التقييمات'],['key'=>'views_count','label'=>'المشاهدات'],
            ['key'=>'status','label'=>'الحالة'],['key'=>'created_at','label'=>'تاريخ الإضافة'],
        ]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="hospitals.csv"');
        echo $csv; exit;
    }
    if ($method==='GET' && $path==='admin/export/doctors.csv') {
        _admin_check();
        $rows = DB::all("
            SELECT d.id,d.fullname_ar,d.fullname_en,d.degree,d.experience_years,d.phone,
                   d.consultation_fee,d.rating,d.reviews_count,d.status,
                   s.name_ar as specialty_name, h.name_ar as hospital_name,
                   g.name_ar as governorate_name, d.created_at
            FROM doctors d
            LEFT JOIN specialties s ON d.specialty_id=s.id
            LEFT JOIN hospitals h ON d.hospital_id=h.id
            LEFT JOIN governorates g ON d.governorate_id=g.id ORDER BY d.id
        ");
        $csv = to_csv($rows, [
            ['key'=>'id','label'=>'المعرف'],['key'=>'fullname_ar','label'=>'الاسم'],
            ['key'=>'specialty_name','label'=>'التخصص'],['key'=>'hospital_name','label'=>'المستشفى'],
            ['key'=>'governorate_name','label'=>'المحافظة'],['key'=>'degree','label'=>'المؤهل'],
            ['key'=>'experience_years','label'=>'الخبرة (سنة)'],['key'=>'phone','label'=>'الهاتف'],
            ['key'=>'consultation_fee','label'=>'سعر الكشف'],['key'=>'rating','label'=>'التقييم'],
            ['key'=>'reviews_count','label'=>'عدد التقييمات'],['key'=>'status','label'=>'الحالة'],
            ['key'=>'created_at','label'=>'تاريخ الإضافة'],
        ]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="doctors.csv"');
        echo $csv; exit;
    }
    if ($method==='GET' && $path==='admin/export/users.csv') {
        _admin_check();
        $rows = DB::all('SELECT id,fullname,email,phone,role,status,last_login,created_at FROM users ORDER BY id');
        $csv = to_csv($rows, [
            ['key'=>'id','label'=>'المعرف'],['key'=>'fullname','label'=>'الاسم'],
            ['key'=>'email','label'=>'البريد'],['key'=>'phone','label'=>'الهاتف'],
            ['key'=>'role','label'=>'الدور'],['key'=>'status','label'=>'الحالة'],
            ['key'=>'last_login','label'=>'آخر دخول'],['key'=>'created_at','label'=>'تاريخ الإنشاء'],
        ]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="users.csv"');
        echo $csv; exit;
    }
