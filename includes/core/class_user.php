<?php

class User {

    // --- GENERAL ---

    public static function user_info($d) {
        $user_id = isset($d['user_id']) && is_numeric($d['user_id']) ? $d['user_id'] : 0;
        $phone = isset($d['phone']) ? preg_replace('~\D+~', '', $d['phone']) : 0;
        if ($user_id) $where = "user_id='".$user_id."'";
        else if ($phone) $where = "phone='".$phone."'";
        else return [
            'id' => 0,
            'access' => 0
        ];
        $q = DB::query("SELECT user_id, phone, access FROM users WHERE ".$where." LIMIT 1;") or die (DB::error());
        if ($row = DB::fetch_row($q)) {
            return [
                'id' => (int) $row['user_id'],
                'access' => (int) $row['access']
            ];
        } else {
            return [
                'id' => 0,
                'access' => 0
            ];
        }
    }

    public static function user_info_by_id($user_id) {
        $q = DB::query("SELECT user_id, plot_id, first_name, last_name, phone, email, last_login
                        FROM users WHERE user_id='".intval($user_id)."' LIMIT 1;") or die (DB::error());
        if ($row = DB::fetch_row($q)) {
            return [
                'user_id'    => (int)$row['user_id'],
                'plot_id'    => $row['plot_id'],
                'first_name' => $row['first_name'],
                'last_name'  => $row['last_name'],
                'phone'      => $row['phone'],
                'email'      => $row['email'],
                'last_login' => $row['last_login']
            ];
        }
        // Дефолтные значения для формы нового пользователя
        return [
            'user_id'    => 0,
            'plot_id'    => '',
            'first_name' => '',
            'last_name'  => '',
            'phone'      => '',
            'email'      => '',
            'last_login' => ''
        ];
    }

    public static function users_list_plots($number) {
        $items = [];
        $q = DB::query("SELECT user_id, plot_id, first_name, email, phone
            FROM users WHERE plot_id LIKE '%".$number."%' ORDER BY user_id;") or die (DB::error());
        while ($row = DB::fetch_row($q)) {
            $plot_ids = explode(',', $row['plot_id']);
            $val = false;
            foreach($plot_ids as $plot_id) if ($plot_id == $number) $val = true;
            if ($val) $items[] = [
                'id'        => (int) $row['user_id'],
                'first_name'=> $row['first_name'],
                'email'     => $row['email'],
                'phone_str' => phone_formatting($row['phone'])
            ];
        }
        return $items;
    }

    public static function users_list($d = []) {
        $search = isset($d['search']) && trim($d['search']) ? $d['search'] : '';
        $offset = isset($d['offset']) && is_numeric($d['offset']) ? $d['offset'] : 0;
        $limit = 20;
        $items = [];
        $where = [];
        $params = [];

        if ($search) {
            // Экранирование спецсимволов для LIKE
            $s = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $where[] = "(first_name LIKE :search OR last_name LIKE :search OR phone LIKE :search OR email LIKE :search)";
            $params[':search'] = $s;
        }
        $where_sql = $where ? "WHERE ".implode(" AND ", $where) : "";

        // Получение списка пользователей через prepare
        $sql = "SELECT user_id, plot_id, first_name, last_name, phone, email, last_login
                FROM users $where_sql ORDER BY user_id LIMIT $offset, $limit;";
        $stmt = DB::connect()->prepare($sql);
        $stmt->execute($params);
        while ($row = $stmt->fetch()) {
            $items[] = [
                'id'         => (int) $row['user_id'],
                'plot_id'    => $row['plot_id'],
                'first_name' => $row['first_name'],
                'last_name'  => $row['last_name'],
                'phone'      => $row['phone'],
                'email'      => $row['email'],
                'last_login' => $row['last_login']
            ];
        }

        // Получение количества для пагинатора
        $sql_count = "SELECT count(*) FROM users $where_sql;";
        $stmt = DB::connect()->prepare($sql_count);
        $stmt->execute($params);
        $count = ($row = $stmt->fetch()) ? $row['count(*)'] : 0;
        $url = 'users?';
        if ($search) $url .= '&search='.$search;
        paginator($count, $offset, $limit, $url, $paginator);
        return ['items' => $items, 'paginator' => $paginator];
    }

    public static function user_edit_window($d = []) {
        $user_id = isset($d['user_id']) ? intval($d['user_id']) : 0;
        HTML::assign('user', self::user_info_by_id($user_id));
        return ['html' => HTML::fetch('./partials/user_edit.html')];
    }

    public static function user_edit_update($d = []) {
        $user_id = isset($d['user_id']) && is_numeric($d['user_id']) ? $d['user_id'] : 0;
        $first_name = trim($d['first_name'] ?? '');
        $last_name = trim($d['last_name'] ?? '');
        $phone = preg_replace('~\D+~', '', $d['phone'] ?? '');
        $email = strtolower(trim($d['email'] ?? ''));
        $plot_id = trim($d['plot_id'] ?? '');
        $plots = implode(',', array_map('trim', explode(',', $plot_id)));
        $offset = isset($d['offset']) ? intval($d['offset']) : 0;

        if (!$first_name || !$last_name || !$phone || !$email) {
            return ['error' => 'Все поля, кроме Plots, обязательны'];
        }

        if ($user_id) {
            $set = "first_name='$first_name', last_name='$last_name', phone='$phone', email='$email', plot_id='$plots'";
            DB::query("UPDATE users SET $set WHERE user_id='$user_id' LIMIT 1;") or die (DB::error());
        } else {
            DB::query("INSERT INTO users (first_name, last_name, phone, email, plot_id) VALUES
                ('$first_name', '$last_name', '$phone', '$email', '$plots');") or die (DB::error());
        }
        return self::users_fetch(['offset' => $offset]);
    }

    public static function user_delete($d) {
        $user_id = isset($d['user_id']) && is_numeric($d['user_id']) ? $d['user_id'] : 0;
        if ($user_id) DB::query("DELETE FROM users WHERE user_id='$user_id' LIMIT 1;") or die (DB::error());
        return self::users_fetch();
    }

    public static function users_fetch($d = []) {
        $info = self::users_list($d);
        HTML::assign('users', $info['items']);
        return ['html' => HTML::fetch('./partials/users_table.html'), 'paginator' => $info['paginator']];
    }
}
