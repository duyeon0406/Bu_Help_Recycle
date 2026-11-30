<?php
/**
 * 대형폐기물 예약 로직.
 *
 * 동시 예약 시 중복/초과 방지:
 *  1) bulky_capacity(지역, 날짜) 행을 SELECT ... FOR UPDATE 로 잠금 → 같은 날짜 예약은 한 트랜잭션씩 순서대로 처리
 *  2) 잠근 상태에서 booked < capacity 확인 후 booked + 1
 *  3) bulky_reservations.active_key UNIQUE → 같은 사용자의 같은 날짜 중복 예약은 DB 수준에서 차단
 *  4) 폼 1회용 토큰(once_field) → 더블클릭·새로고침 재전송 차단
 */

function bulky_items_active(): array
{
    return q('SELECT * FROM bulky_items WHERE active=1 ORDER BY name, fee')->fetchAll();
}

/** 예약 가능한 날짜인지 (내일 ~ N일 후, 일요일 제외) */
function bulky_date_ok(string $date): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) return false;
    $min = new DateTimeImmutable('tomorrow');
    $max = $min->modify('+' . ((int)cfg('bulky_max_days') - 1) . ' days');
    return $d >= $min && $d <= $max && $d->format('w') !== '0';
}

/** 날짜별 잔여 수량 (capacity 행이 없으면 지역 기본값) */
function bulky_remaining(int $regionId, string $from, string $to): array
{
    $cap = (int)q('SELECT bulky_daily_cap FROM regions WHERE id=?', [$regionId])->fetchColumn();
    $rows = q('SELECT pickup_date, capacity, booked FROM bulky_capacity WHERE region_id=? AND pickup_date BETWEEN ? AND ?', [$regionId, $from, $to])->fetchAll();
    $map = [];
    foreach ($rows as $r) $map[$r['pickup_date']] = max(0, (int)$r['capacity'] - (int)$r['booked']);
    return [$map, $cap];
}

/**
 * @param array $qty [bulky_item_id => 수량]
 * @return array 생성된 예약
 * @throws RuntimeException 사용자에게 보여줄 오류
 */
function bulky_reserve(int $userId, int $regionId, string $date, string $address, string $phone, array $qty): array
{
    if (!bulky_date_ok($date)) throw new RuntimeException('예약할 수 없는 날짜입니다. (내일부터 ' . cfg('bulky_max_days') . '일 이내, 일요일 제외)');

    // 수수료는 클라이언트 값을 믿지 않고 서버에서 다시 계산
    $items = [];
    $total = 0;
    $prices = [];
    foreach (bulky_items_active() as $b) $prices[(int)$b['id']] = $b;
    foreach ($qty as $id => $n) {
        $id = (int)$id; $n = (int)$n;
        if ($n <= 0) continue;
        if (!isset($prices[$id])) throw new RuntimeException('존재하지 않는 품목이 포함되어 있습니다.');
        if ($n > 20) throw new RuntimeException('한 품목은 20개까지 예약할 수 있습니다.');
        $fee = (int)$prices[$id]['fee'];
        $items[] = [$id, $prices[$id]['name'] . ' (' . $prices[$id]['spec'] . ')', $n, $fee, $fee * $n];
        $total += $fee * $n;
    }
    if (!$items) throw new RuntimeException('배출할 품목을 1개 이상 선택하세요.');

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // 해당 날짜의 수용량 행을 (없으면) 만들고 잠근다
        q('INSERT IGNORE INTO bulky_capacity(region_id, pickup_date, capacity, booked)
           SELECT id, ?, bulky_daily_cap, 0 FROM regions WHERE id=?', [$date, $regionId]);
        $cap = q('SELECT capacity, booked FROM bulky_capacity WHERE region_id=? AND pickup_date=? FOR UPDATE', [$regionId, $date])->fetch();
        if (!$cap) throw new RuntimeException('지역 정보가 올바르지 않습니다.');
        if ((int)$cap['booked'] >= (int)$cap['capacity']) throw new RuntimeException('선택한 날짜는 예약이 마감되었습니다. 다른 날짜를 선택하세요.');

        $code = 'BK' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
        try {
            q('INSERT INTO bulky_reservations(code, user_id, region_id, pickup_date, address, phone, total_fee) VALUES(?,?,?,?,?,?,?)',
                [$code, $userId, $regionId, $date, $address, $phone, $total]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') throw new RuntimeException('이미 같은 날짜에 예약이 있습니다. 기존 예약을 확인하세요.');
            throw $e;
        }
        $rid = (int)$pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO bulky_reservation_items(reservation_id, bulky_item_id, item_name, qty, unit_fee, subtotal) VALUES(?,?,?,?,?,?)');
        foreach ($items as $it) $ins->execute([$rid, ...$it]);
        q('UPDATE bulky_capacity SET booked = booked + 1 WHERE region_id=? AND pickup_date=?', [$regionId, $date]);
        $pdo->commit();
        return ['id' => $rid, 'code' => $code, 'total' => $total];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** 예약 취소 (수량 반환) */
function bulky_cancel(int $reservationId, ?int $onlyUserId = null): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    $r = q('SELECT * FROM bulky_reservations WHERE id=? FOR UPDATE', [$reservationId])->fetch();
    if (!$r || $r['status'] !== 'reserved' || ($onlyUserId !== null && ((int)$r['user_id'] !== $onlyUserId || $r['pickup_date'] <= date('Y-m-d')))) { $pdo->rollBack(); return false; }
    q('SELECT booked FROM bulky_capacity WHERE region_id=? AND pickup_date=? FOR UPDATE', [$r['region_id'], $r['pickup_date']]);
    q("UPDATE bulky_reservations SET status='canceled' WHERE id=?", [$reservationId]);
    q('UPDATE bulky_capacity SET booked = GREATEST(booked - 1, 0) WHERE region_id=? AND pickup_date=?', [$r['region_id'], $r['pickup_date']]);
    $pdo->commit();
    return true;
}
