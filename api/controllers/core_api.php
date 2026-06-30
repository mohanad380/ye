<?php

    /* ============== الإحصائيات ============== */
    if ($method==='GET' && $path==='stats') {
        $data = cache_get('api_stats');
        if (!$data) {
            $data = [
                'hospitals'    => (int)DB::scalar("SELECT COUNT(*) FROM hospitals WHERE status='active'"),
                'doctors'      => (int)DB::scalar("SELECT COUNT(*) FROM doctors WHERE status='active'"),
                'specialties'  => (int)DB::scalar("SELECT COUNT(*) FROM specialties"),
                'governorates' => (int)DB::scalar("SELECT COUNT(*) FROM governorates"),
            ];
            cache_set('api_stats', $data, 3600); // 1 hour cache
        }
        json_response($data);
    }

    /* ============== المحافظات والمدن ============== */
    if ($method==='GET' && $path==='governorates') {
        $data = cache_get('api_governorates');
        if (!$data) {
            $data = DB::all('SELECT * FROM governorates ORDER BY name_ar');
            cache_set('api_governorates', $data, 86400); // 24 hours cache
        }
        json_response(['data' => $data]);
    }
    if ($method==='GET' && route_match('governorates/:id/cities', $path, $p)) {
        json_response(['data' => DB::all('SELECT * FROM cities WHERE governorate_id=? ORDER BY name_ar', [$p['id']])]);
    }
    if ($method==='GET' && $path==='cities') {
        $gov = $_GET['governorate_id'] ?? null;
        if ($gov) {
            json_response(['data' => DB::all('SELECT * FROM cities WHERE governorate_id=? ORDER BY name_ar', [$gov])]);
        }
        json_response(['data' => DB::all('SELECT * FROM cities ORDER BY name_ar')]);
    }

    /* ============== التخصصات ============== */
    if ($method==='GET' && $path==='specialties') {
        $data = cache_get('api_specialties');
        if (!$data) {
            $data = DB::all("
                SELECT s.*, (SELECT COUNT(*) FROM doctors d WHERE d.specialty_id=s.id AND d.status='active') as doctors_count
                FROM specialties s ORDER BY s.name_ar
            ");
            cache_set('api_specialties', $data, 3600);
        }
        json_response(['data' => $data]);
    }
    if ($method==='GET' && route_match('specialties/:id', $path, $p)) {
        json_response(['data' => DB::first('SELECT * FROM specialties WHERE id=?', [$p['id']])]);
    }

    /* ============== البحث الذكي ============== */
    if ($method==='GET' && $path==='search') {
        $q = trim($_GET['q'] ?? '');
        if ($q==='') json_response(['hospitals'=>[],'doctors'=>[],'specialties'=>[]]);
        $term = "%$q%";
        json_response([
            'hospitals' => DB::all("
                SELECT h.id, h.name_ar, h.type, h.area, h.rating, h.is_verified, h.verification_level, g.name_ar as governorate_name
                FROM hospitals h LEFT JOIN governorates g ON h.governorate_id=g.id
                WHERE h.status='active' AND (h.name_ar LIKE ? OR h.address LIKE ? OR h.area LIKE ?)
                ORDER BY h.rating DESC LIMIT 8
            ", [$term,$term,$term]),
            'doctors' => DB::all("
                SELECT d.id, d.fullname_ar, d.image, d.rating, d.is_verified, d.verification_level, s.name_ar as specialty_name
                FROM doctors d LEFT JOIN specialties s ON d.specialty_id=s.id
                WHERE d.status='active' AND (d.fullname_ar LIKE ? OR d.sub_specialty LIKE ?)
                ORDER BY d.rating DESC LIMIT 8
            ", [$term,$term]),
            'specialties' => DB::all("SELECT id, name_ar, icon FROM specialties WHERE name_ar LIKE ? LIMIT 5", [$term]),
        ]);
    }

    /* ============== أرقام الطوارئ ============== */
    if ($method==='GET' && $path==='emergency') {
        $gov = $_GET['governorate_id'] ?? null;
        if ($gov) {
            $rows = DB::all("
                SELECT e.*, g.name_ar as gov_name FROM emergency_contacts e
                LEFT JOIN governorates g ON e.governorate_id=g.id
                WHERE e.is_active=1 AND (e.governorate_id=? OR e.governorate_id IS NULL)
                ORDER BY e.governorate_id IS NULL DESC
            ", [$gov]);
        } else {
            $rows = DB::all("
                SELECT e.*, g.name_ar as gov_name FROM emergency_contacts e
                LEFT JOIN governorates g ON e.governorate_id=g.id
                WHERE e.is_active=1 ORDER BY e.governorate_id IS NULL DESC
            ");
        }
        json_response(['data' => $rows]);
    }

    /* ============== المقالات ============== */
    if ($method==='GET' && $path==='articles') {
        $featured = $_GET['featured'] ?? '';
        $limit = (int)($_GET['limit'] ?? 12);
        $sql = $featured === '1'
            ? "SELECT * FROM articles WHERE status='published' AND is_featured=1 ORDER BY published_at DESC LIMIT $limit"
            : "SELECT * FROM articles WHERE status='published' ORDER BY published_at DESC LIMIT $limit";
        json_response(['data' => DB::all($sql)]);
    }
    if ($method==='GET' && route_match('articles/:slug', $path, $p)) {
        $a = DB::first("SELECT * FROM articles WHERE slug=? AND status='published'", [$p['slug']]);
        if (!$a) json_response(['error'=>'Article not found'], 404);
        DB::exec('UPDATE articles SET views_count=views_count+1 WHERE id=?', [$a['id']]);
        json_response(['data'=>$a]);
    }

