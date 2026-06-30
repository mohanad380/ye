<?php

    /* ============== المستشفيات ============== */
    if ($method==='GET' && $path==='hospitals') {
        $q            = $_GET['q'] ?? '';
        $type         = $_GET['type'] ?? '';
        $exclude_type = $_GET['exclude_type'] ?? '';
        $gov          = $_GET['governorate_id'] ?? '';
        $city         = $_GET['city_id'] ?? '';
        $featured     = $_GET['featured'] ?? '';
        $sort         = $_GET['sort'] ?? 'rating';
        [$page, $limit, $offset] = paginate((int)($_GET['page'] ?? 1), (int)($_GET['limit'] ?? 12));

        $where = ["h.status='active'"];
        $bind  = [];
        if ($q !== '') {
            $where[] = '(h.name_ar LIKE ? OR h.address LIKE ? OR h.area LIKE ?)';
            $bind[] = "%$q%"; $bind[] = "%$q%"; $bind[] = "%$q%";
        }
        if ($type) { $where[] = 'h.type=?';           $bind[] = $type; }
        if ($exclude_type) { $where[] = 'h.type!=?';  $bind[] = $exclude_type; }
        if ($gov)  { $where[] = 'h.governorate_id=?'; $bind[] = $gov; }
        if ($city) { $where[] = 'h.city_id=?';        $bind[] = $city; }
        if ($featured === '1') $where[] = 'h.is_featured=1';

        $orderMap = [
            'rating'  => 'h.rating DESC, h.reviews_count DESC',
            'newest'  => 'h.created_at DESC',
            'name'    => 'h.name_ar ASC',
            'views'   => 'h.views_count DESC',
        ];
        $order = $orderMap[$sort] ?? $orderMap['rating'];
        $whereSql = implode(' AND ', $where);

        $rows = DB::all("
            SELECT h.*, g.name_ar as governorate_name, c.name_ar as city_name
            FROM hospitals h
            LEFT JOIN governorates g ON h.governorate_id=g.id
            LEFT JOIN cities c ON h.city_id=c.id
            WHERE $whereSql ORDER BY $order LIMIT $limit OFFSET $offset
        ", $bind);
        $total = (int)DB::scalar("SELECT COUNT(*) FROM hospitals h WHERE $whereSql", $bind);

        json_response([
            'data' => $rows,
            'pagination' => ['page'=>$page,'limit'=>$limit,'total'=>$total,'pages'=>(int)ceil($total/$limit)]
        ]);
    }

    if ($method==='GET' && route_match('hospitals/:id', $path, $p)) {
        $id = (int)$p['id'];
        $h = DB::first("
            SELECT h.*, g.name_ar as governorate_name, c.name_ar as city_name
            FROM hospitals h LEFT JOIN governorates g ON h.governorate_id=g.id
            LEFT JOIN cities c ON h.city_id=c.id WHERE h.id=?
        ", [$id]);
        if (!$h) json_response(['error'=>'Hospital not found'], 404);
        DB::exec('UPDATE hospitals SET views_count=views_count+1 WHERE id=?', [$id]);

        $is_favorite = false;
        $u = current_user();
        if ($u) {
            $is_favorite = (bool)DB::scalar("SELECT 1 FROM favorites WHERE user_id=? AND entity_type='hospital' AND entity_id=?", [$u['id'], $id]);
        }
        $h['is_favorite'] = $is_favorite;

        $doctors = DB::all("
            SELECT d.*, s.name_ar as specialty_name, s.icon as specialty_icon
            FROM doctors d LEFT JOIN specialties s ON d.specialty_id=s.id
            WHERE d.hospital_id=? AND d.status='active' ORDER BY d.rating DESC LIMIT 20
        ", [$id]);
        $reviews = DB::all("
            SELECT r.*, u.fullname, u.avatar FROM reviews r LEFT JOIN users u ON r.reviewer_id=u.id
            WHERE r.hospital_id=? AND r.status='approved' ORDER BY r.created_at DESC LIMIT 20
        ", [$id]);
        json_response(['data'=>$h, 'doctors'=>$doctors, 'reviews'=>$reviews]);
    }

