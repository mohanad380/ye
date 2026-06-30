<?php

    /* ============== التقييمات ============== */
    if ($method==='POST' && $path==='reviews') {
        $u = current_user();
        if (!$u) json_response(['error'=>'يجب تسجيل الدخول'], 401);
        $b = read_json_body();
        $hospital_id = !empty($b['hospital_id']) ? (int)$b['hospital_id'] : null;
        $doctor_id   = !empty($b['doctor_id']) ? (int)$b['doctor_id'] : null;
        $rating      = (int)($b['rating'] ?? 0);
        $title       = $b['title'] ?? null;
        $comment     = $b['comment'] ?? null;
        if ($rating < 1 || $rating > 5) json_response(['error'=>'التقييم بين 1 و 5'], 400);
        if (!$hospital_id && !$doctor_id) json_response(['error'=>'يجب تحديد المستشفى أو الطبيب'], 400);
        DB::exec(
            "INSERT INTO reviews (reviewer_id,hospital_id,doctor_id,rating,title,comment,status) VALUES (?,?,?,?,?,?,'approved')",
            [$u['id'], $hospital_id, $doctor_id, $rating, $title, $comment]
        );
        if ($hospital_id) {
            DB::exec("UPDATE hospitals SET 
                rating=(SELECT AVG(rating) FROM reviews WHERE hospital_id=? AND status='approved'),
                reviews_count=(SELECT COUNT(*) FROM reviews WHERE hospital_id=? AND status='approved')
                WHERE id=?", [$hospital_id, $hospital_id, $hospital_id]);
        }
        if ($doctor_id) {
            DB::exec("UPDATE doctors SET 
                rating=(SELECT AVG(rating) FROM reviews WHERE doctor_id=? AND status='approved'),
                reviews_count=(SELECT COUNT(*) FROM reviews WHERE doctor_id=? AND status='approved')
                WHERE id=?", [$doctor_id, $doctor_id, $doctor_id]);
        }
        json_response(['success'=>true,'message'=>'شكرًا لتقييمك']);
    }

    /* ============== المفضلة ============== */
    if ($method==='POST' && $path==='favorites') {
        $u = current_user();
        if (!$u) json_response(['error'=>'يجب تسجيل الدخول'], 401);
        $b = read_json_body();
        $type = !empty($b['hospital_id']) ? 'hospital' : (!empty($b['doctor_id']) ? 'doctor' : null);
        $id   = $b['hospital_id'] ?? $b['doctor_id'] ?? null;
        if (!$type || !$id) json_response(['error' => 'يجب تحديد العنصر'], 400);

        $exists = DB::scalar("SELECT id FROM favorites WHERE user_id=? AND entity_type=? AND entity_id=?", [$u['id'], $type, $id]);
        if ($exists) {
            DB::exec("DELETE FROM favorites WHERE id=?", [$exists]);
            json_response(['success'=>true, 'action'=>'removed', 'message'=>'تمت الإزالة من المفضلة']);
        } else {
            DB::exec("INSERT INTO favorites (user_id, entity_type, entity_id) VALUES (?,?,?)",
                [$u['id'], $type, $id]);
            json_response(['success'=>true, 'action'=>'added', 'message'=>'تمت الإضافة إلى المفضلة']);
        }
    }
    if ($method==='GET' && $path==='favorites') {
        $u = current_user();
        if (!$u) json_response(['error'=>'يجب تسجيل الدخول'], 401);
        $rows = DB::all("
            SELECT f.*,
                h.name_ar as hospital_name, h.rating as hospital_rating,
                d.fullname_ar as doctor_name, d.rating as doctor_rating,
                s.name_ar as specialty_name
            FROM favorites f
            LEFT JOIN hospitals h ON (f.entity_type='hospital' AND f.entity_id=h.id)
            LEFT JOIN doctors d ON (f.entity_type='doctor' AND f.entity_id=d.id)
            LEFT JOIN specialties s ON d.specialty_id=s.id
            WHERE f.user_id=? ORDER BY f.created_at DESC
        ", [$u['id']]);
        json_response(['data'=>$rows]);
    }
    if ($method==='DELETE' && route_match('favorites/:id', $path, $p)) {
        $u = current_user();
        if (!$u) json_response(['error'=>'يجب تسجيل الدخول'], 401);
        DB::exec("DELETE FROM favorites WHERE id=? AND user_id=?", [$p['id'], $u['id']]);
        json_response(['success'=>true]);
    }

    /* ============== المواعيد ============== */
    if ($method==='POST' && $path==='appointments') {
        $u = current_user();
        if (!$u) json_response(['error'=>'يجب تسجيل الدخول لحجز موعد'], 401);
        $b = read_json_body();
        if (!$b['doctor_id'] || !$b['patient_name'] || !$b['patient_phone'] || !$b['appointment_date'] || !$b['appointment_time']) {
            json_response(['error'=>'البيانات الأساسية مطلوبة'], 400);
        }
        $r = DB::exec("
            INSERT INTO appointments (user_id,doctor_id,patient_name,patient_phone,appointment_date,appointment_time,notes)
            VALUES (?,?,?,?,?,?,?)",
            [$u['id'], $b['doctor_id'], $b['patient_name'], $b['patient_phone'],
             $b['appointment_date'], $b['appointment_time'], $b['notes'] ?? null]);
        json_response(['success'=>true,'id'=>(int)$r['last_id'],'message'=>'تم تقديم طلب الحجز بنجاح']);
    }

    if ($method==='GET' && $path==='my/appointments') {
        $u = current_user();
        if (!$u) json_response(['error'=>'يجب تسجيل الدخول'], 401);
        json_response(['data' => DB::all("
            SELECT a.*, d.fullname_ar as doctor_name, h.name_ar as hospital_name, s.name_ar as specialty_name
            FROM appointments a
            LEFT JOIN doctors d ON a.doctor_id=d.id
            LEFT JOIN hospitals h ON d.hospital_id=h.id
            LEFT JOIN specialties s ON d.specialty_id=s.id
            WHERE a.user_id=? ORDER BY a.created_at DESC
        ", [$u['id']])]);
    }

