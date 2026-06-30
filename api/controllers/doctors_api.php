<?php

    /* ============== الأطباء ============== */
    if ($method==='GET' && $path==='doctors') {
        $q         = $_GET['q'] ?? '';
        $specialty = $_GET['specialty_id'] ?? '';
        $gov       = $_GET['governorate_id'] ?? '';
        $city      = $_GET['city_id'] ?? '';
        $hospital  = $_GET['hospital_id'] ?? '';
        $featured  = $_GET['featured'] ?? '';
        $sort      = $_GET['sort'] ?? 'rating';
        [$page,$limit,$offset] = paginate((int)($_GET['page'] ?? 1), (int)($_GET['limit'] ?? 12));

        $where = ["d.status='active'"];
        $bind  = [];
        if ($q !== '') {
            $where[] = '(d.fullname_ar LIKE ? OR d.bio LIKE ? OR d.sub_specialty LIKE ?)';
            $bind[] = "%$q%"; $bind[] = "%$q%"; $bind[] = "%$q%";
        }
        if ($specialty) { $where[]='d.specialty_id=?';   $bind[]=$specialty; }
        if ($gov)       { $where[]='d.governorate_id=?'; $bind[]=$gov; }
        if ($city)      { $where[]='d.city_id=?';        $bind[]=$city; }
        if ($hospital)  { $where[]='d.hospital_id=?';    $bind[]=$hospital; }
        if ($featured === '1') $where[] = 'd.is_featured=1';

        $orderMap = [
            'rating'     => 'd.rating DESC, d.reviews_count DESC',
            'experience' => 'd.experience_years DESC',
            'fee_low'    => 'd.consultation_fee ASC',
            'fee_high'   => 'd.consultation_fee DESC',
            'name'       => 'd.fullname_ar ASC',
        ];
        $order = $orderMap[$sort] ?? $orderMap['rating'];
        $whereSql = implode(' AND ', $where);

        $rows = DB::all("
            SELECT d.*, s.name_ar as specialty_name, s.icon as specialty_icon,
                   h.name_ar as hospital_name, g.name_ar as governorate_name
            FROM doctors d
            LEFT JOIN specialties s ON d.specialty_id=s.id
            LEFT JOIN hospitals h ON d.hospital_id=h.id
            LEFT JOIN governorates g ON d.governorate_id=g.id
            WHERE $whereSql ORDER BY $order LIMIT $limit OFFSET $offset
        ", $bind);
        $total = (int)DB::scalar("SELECT COUNT(*) FROM doctors d WHERE $whereSql", $bind);

        json_response([
            'data' => $rows,
            'pagination' => ['page'=>$page,'limit'=>$limit,'total'=>$total,'pages'=>(int)ceil($total/$limit)]
        ]);
    }

    if ($method==='GET' && route_match('doctors/:id', $path, $p)) {
        $id = (int)$p['id'];
        $d = DB::first("
            SELECT d.*, s.name_ar as specialty_name, s.icon as specialty_icon,
                   h.name_ar as hospital_name, h.id as hospital_id_ref,
                   g.name_ar as governorate_name, ct.name_ar as city_name
            FROM doctors d
            LEFT JOIN specialties s ON d.specialty_id=s.id
            LEFT JOIN hospitals h ON d.hospital_id=h.id
            LEFT JOIN governorates g ON d.governorate_id=g.id
            LEFT JOIN cities ct ON d.city_id=ct.id
            WHERE d.id=?
        ", [$id]);
        if (!$d) json_response(['error'=>'Doctor not found'], 404);
        DB::exec('UPDATE doctors SET views_count=views_count+1 WHERE id=?', [$id]);
        
        $is_favorite = false;
        $u = current_user();
        if ($u) {
            $is_favorite = (bool)DB::scalar("SELECT 1 FROM favorites WHERE user_id=? AND entity_type='doctor' AND entity_id=?", [$u['id'], $id]);
        }
        $d['is_favorite'] = $is_favorite;

        $reviews = DB::all("
            SELECT r.*, u.fullname, u.avatar FROM reviews r LEFT JOIN users u ON r.reviewer_id=u.id
            WHERE r.doctor_id=? AND r.status='approved' ORDER BY r.created_at DESC LIMIT 20
        ", [$id]);
        json_response(['data'=>$d, 'reviews'=>$reviews]);
    }

