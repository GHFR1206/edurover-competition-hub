#pragma once

#include "line_follow.h"

namespace edu {
// [RUTE-01] Arah di simpang dan jarak nominal sejak keluar simpang sebelumnya.
// Nol berarti jarak belum diketahui. Tanda negatif ke kiri, positif ke kanan.
struct Way {
  int dir;
  float cm;
  const char *name;
};
#if !defined(EDU_OUTER_UPPER_ROUTE) || EDU_OUTER_UPPER_ROUTE
// Jalur atas luar (73 cm -> 17.1 cm -> takik -> 18+18.8+49 cm -> 22 cm -> Acuan objek):
// lebih cepat dan jauh lebih sedikit tikungan siku 90° dibandingkan gigi 19 cm.
static Way path[] = {{1, 15.2f, "START - kanan"},
                        {-1, 16.5f, "Segitiga - kiri"},
                        {1, 13.0f, "Serong kanan"},
                        {-1, 22.0f, "Serong kiri"},
                        {0, 18.0f, "Lurus cek merah"},
                        {1, 0.0f, "Hindari merah - kanan"},
                        {0, 13.5f, "Lewati cabang merah"},
                        {-1, 9.2f, "Masuk kelok"},
                        {-1, 156.5f, "Belok CP1"},
                        {-1, 21.0f, "Sesudah CP1"},
                        {1, 35.3f, "Masuk angka 8"},
                        {1, 0.0f, "Tengah angka 8"},
                        {1, 0.0f, "Keluar angka 8"},
                        {0, 45.0f, "Lurus jalur luar"},
                        {1, 24.5f, "Siku kiri bawah"},
                        {1, 73.0f, "Siku kiri atas"},
                        {1, 17.1f, "Turun takik"},
                        {-1, 0.0f, "Keluar takik"},
                        {1, 85.8f, "Turun ke objek"},
                        {-1, 22.0f, "Acuan objek"},
                        {-1, 23.3f, "Cabang ungu"},
                        {1, 19.6f, "Cabang pink"},
                        {1, 15.5f, "Menuju CP2"},
                        {-1, 16.5f, "Siku CP2"},
                        {1, 30.3f, "Masuk ruas CP2"},
                        {1, 0.0f, "Kotak akhir"},
                        {-1, 23.5f, "Biru kedua"},
                        {-1, 0.0f, "Keluar kotak"},
                        {0, 23.5f, "Lurus, lewati cabang"}};
constexpr int COUNT = sizeof(path) / sizeof(path[0]);
constexpr int CP1 = 9, PICK = 20, DROP = 21, CP2 = 25;
#else
// Jalur atas dalam (25.2 cm + 9 tikungan siku dua gigi 19 cm -> Acuan objek).
constexpr Way path[] = {{1, 15.2f, "START - kanan"},
                        {-1, 16.5f, "Segitiga - kiri"},
                        {1, 13.0f, "Serong kanan"},
                        {-1, 22.0f, "Serong kiri"},
                        {0, 18.0f, "Lurus cek merah"},
                        {1, 0.0f, "Hindari merah - kanan"},
                        {0, 13.5f, "Lewati cabang merah"},
                        {-1, 9.2f, "Masuk kelok"},
                        {-1, 156.5f, "Belok CP1"},
                        {-1, 21.0f, "Sesudah CP1"},
                        {1, 35.3f, "Masuk angka 8"},
                        {1, 0.0f, "Tengah angka 8"},
                        {1, 0.0f, "Keluar angka 8"},
                        {1, 45.0f, "Jalur atas"},
                        {1, 25.2f, "Siku atas"},
                        {-1, 15.4f, "Gigi 1 naik"},
                        {1, 19.0f, "Gigi 1 atas kiri"},
                        {1, 17.0f, "Gigi 1 turun"},
                        {-1, 19.0f, "Lembah gigi"},
                        {-1, 16.2f, "Gigi 2 naik"},
                        {1, 19.0f, "Gigi 2 atas kiri"},
                        {1, 16.2f, "Gigi 2 turun"},
                        {-1, 19.0f, "Keluar gigi"},
                        {-1, 15.5f, "Naik dinding objek"},
                        {1, 26.3f, "Acuan objek"},
                        {-1, 23.3f, "Cabang ungu"},
                        {1, 19.6f, "Cabang pink"},
                        {1, 15.5f, "Menuju CP2"},
                        {-1, 16.5f, "Siku CP2"},
                        {1, 30.3f, "Masuk ruas CP2"},
                        {1, 0.0f, "Kotak akhir"},
                        {-1, 23.5f, "Biru kedua"},
                        {-1, 0.0f, "Keluar kotak"},
                        {0, 23.5f, "Lurus, lewati cabang"}};
constexpr int COUNT = sizeof(path) / sizeof(path[0]);
constexpr int CP1 = 9, PICK = 25, DROP = 26, CP2 = 30;
#endif
// [RUTE-02] Nilai uji. Ukur ulang sebelum menjalankan misi di arena.
struct Settings {
  int base = 160, trimL = 0, trimR = 0;
  float axle = 2.0f, early = 1, target = 0, jaw = 0; // cm dari TCS untuk target dan titik jepit
  bool wide = false, backSafe = BACK_SAFE, lineOnly = false;
  uint32_t servoMs = 700;
};
struct Frame {
  uint32_t ms;
  float l, r; // jarak absolut masing-masing roda, termasuk saat mundur
  Reading ir;
  ColorId color;
  // [RUTE-03] Pulsa encoder satu arah selalu menambah jarak tempuh.
  float pos() const {
    return (l + r) / 2;
  }
};
enum Phase {
  FOLLOW,
  ADVANCE,
  TURN,
  APPROACH,
  ALIGN,
  GRIP,
  RETURNING,
  AVOID,
  LOST,
  BACK,
  SEARCH,
  REACQUIRE,
  HALT,
  DONE
};
// [RUTE-13] Riwayat awal hanya sah jika garis tunggal dekat pusat array.
inline bool readyAtStart(Reading ir) {
  return ir.kind == TRACK && fabsf(ir.e) <= 1;
}
// ID stabil untuk dashboard, termasuk bila rute dalam dipilih saat build.
constexpr int startSteps[] = {0, CP1, CP1+1, CP1+4, PICK, CP2};
constexpr int START_COUNT = sizeof(startSteps)/sizeof(startSteps[0]);
inline bool validMode(int mode) {
  return mode==0 || mode==1 || mode==2 || mode==3 || mode==8 || mode==9;
}
// Indeks satu byte untuk CSV. Nama dicetak saat unduh, di luar controlTick.
enum Decision : uint8_t {
  NAV_NORMAL, FIG_SLOW, FIG_WING, FIG_CENTER, WAIT_DEPART, WAIT_MOVE, WAIT_CENTER,
  LOCK_LINE, BRAKE_LINE, SETTLE_LINE, EXIT_OK, TURN_LIMIT, CHECK_ZERO,
  SOFT_CURVE, PAD_STEER, BLUE_REPEAT, PAD_LIMIT, PAD_FORK, PAD_EXIT, DROP_CLEAR, DROP_MOVE, DROP_LOCK, DROP_LIMIT, CP2_CENTER, PAD_PASS, PAD_REALIGN, PAD_DRIFT
};
inline const char *decisionName(Decision why) {
  static const char *const names[] = {
    "-", "FIG_SLOW", "FIG_WING", "FIG_CENTER", "WAIT_DEPART", "WAIT_MOVE", "WAIT_CENTER",
    "LOCK_LINE", "BRAKE_LINE", "SETTLE_LINE", "EXIT_OK", "TURN_LIMIT", "CHECK_ZERO",
    "SOFT_CURVE", "PAD_STEER", "BLUE_REPEAT", "PAD_LIMIT", "PAD_FORK", "PAD_EXIT", "DROP_CLEAR", "DROP_MOVE", "DROP_LOCK", "DROP_LIMIT", "CP2_CENTER", "PAD_PASS", "PAD_REALIGN", "PAD_DRIFT"
  };
  static_assert(sizeof(names)/sizeof(names[0]) == PAD_DRIFT+1, "decision names");
  return names[why];
}
struct Nav {
  void resetMission() { *this = Nav{}; }
  Decision decision = NAV_NORMAL;
  bool cp2Pivot = false;
  uint8_t cp2Sweep = 0;
  bool padPassUsed = false;
  float padPassL = 0, padPassR = 0;
  uint32_t padPassMs = 0;
  struct PadStop {
    bool limited = false, adjusted = false, moving = false;
    uint8_t rightHits = 0;
    uint32_t since = 0, rightSince = 0;
    float l = 0, r = 0;
    void mark(const Frame &f) { since = f.ms; l = f.l; r = f.r; }
  } padStop;
  uint8_t blueAwards = 0;
  bool figWing = false, figPivot = false, figDirect = false, confirmingZero = false;
  float figPeak = 0, zeroPos = 0;
  uint32_t zeroSince = 0;
  // Pada koridor ungu -> pink gunakan kembali kemudi FOLLOW V28.20.
  bool toPink() const {
    return !cfg.lineOnly && carrying && step == DROP;
  }
  bool pinkTurn() const {
    return toPink() && phase == TURN && dir == 1 && !arcTurn && !returnTurn && !holdStep;
  }
  bool figureEntry() const {
    return !cfg.lineOnly && cp == 1 && step == CP1+3 && lastBlueStep < 0;
  }
  int startId = 0, corrections = 0;
  float previousOdo = 0, excluded = 0;
  // Panggil pada Nav baru sebelum START. Tidak membuat event atau skor fiktif.
  bool setStart(int id) {
    if (id < 0 || id >= START_COUNT) return false;
    startId = cfg.lineOnly ? 0 : id;
    step = startSteps[startId];
    cp = step >= CP2 ? 2 : step >= CP1 ? 1 : 0;
    return true;
  }
  float progress(const Frame &f) const {
    return fmaxf(0, f.pos() - route0 - excluded);
  }
  void anchor(const Frame &f, int target) {
    if (step != target) ++corrections;
    step = target;
    segmentLate = false;
    route0 = f.pos();
    excluded = 0;
    routeTime = f.ms;
    hits = 0;
    rechecking = false;
  }
  // Ambang lunak, bukan bukti bahwa garis atau simpang sudah terlewat.
  // Dikunci sampai anchor warna yang sah atau manuver yang sudah terverifikasi.
  bool segmentLate = false;
  float maxSegment() const {
    if (step >= COUNT) return 240.f;
    if (step == 0) return 26.f;
    if (step == CP1 || step == CP2) return 78.f;
    if (step == CP1+1 || step == CP1+2 || step == CP1+3) return 82.f;
    if (step == COUNT-2) return 65.f;
    if (step == 6 || (COUNT == 29 && step == 13)) return path[step].cm + path[step+1].cm + 15.f;
    return path[step].cm > 0 ? path[step].cm * 1.55f + 10.f : 45.f;
  }
  float redJunction = -1; // odometri saat IR pertama kali mengonfirmasi T
  // Perintah fisik disimpan terpisah dari indeks peta.
  bool pickCommand = false, freeReturn = false, holdStep = false;
  bool redLocked = false, padLocked = false, blueLocked = false, yellowLocked = false;
  bool zoneMapped = false, triedBlack = false;
  float clearRun = 0;
  bool placed = false, pendingSkip = false;
  bool pendingCP = false;
  int cpSamples = 0;
  float cpRestart = 0;
  uint32_t cpRestartMs = 0;
  bool straightLost() const {
    return phase == LOST && resume == TURN && dir == 0;
  }
  bool crossedWide = false;
  bool reversing = false, reverseLocked = false, ignoreBackFork = false;
  float knownBack = 0, backLimit = 0, forwardSinceBack = 0, probeLimit = 0;
  // Terpisah dari AVOID/RETURNING. Aktif sejak perintah mundur pertama
  // sampai IR mengunci lagi, termasuk selama sapuan sesudah mundur.
  bool retreatActive = false, blockMarker = false, blackConfirmed = false;
  int blackHits = 0;
  float blackAt = 0;
  float backCeiling = 0, unguidedLimit = 0, reversedCm = 0;
  bool targetFixed = false, probingFork = false, forkTried = false;
  Kind probeKind = ZERO;
  float forkL = 0, forkR = 0;
  uint32_t forkMs = 0, forkCheckMs = 0;
  bool forkChecking = false;
  uint32_t blackMs = 0;
  bool markerBridge = false, bridgeUsed = false;
  float bridgePos = 0;
  uint32_t bridgeMs = 0;
  bool startProbe = false; // Hanya aktif saat mulai dengan warna belum pasti.
  bool rechecking = false;
  uint32_t recheckMs = 0;
  float recheckCm = 0;
  int normalHits = 0, recheckZero = 0, recheckWrongDir = 0;
  Settings cfg;
  Steering steer;
  Phase phase = FOLLOW;
  const char *label = "TRACK";
  int step = 0, cp = 0, bonus = 0, dir = 0, hits = 0, relock = 0, side = 0;
  Kind candidate = ZERO;
  Kind rejectedFork = ZERO;
  uint32_t rejectedMs = 0, exitAlignMs = 0;
  float rejectedPos = 0, exitAlignPos = 0;
  bool exitAlign = false;
  int exitEdge = 0;
  bool carrying = false, history = false, departed = false, returnTurn = false, arcTurn = false,
       white = false, redClear = false;
  float zoneL = 0, zoneR = 0, last = 0, origin = 0, left0 = 0, right0 = 0, route0 = 0, entry = 0,
        travel = 0, zone0 = 0, lost0 = 0, redLimit = 0;
  float pivotL0 = 0, pivotR0 = 0, lostL0 = 0, lostR0 = 0;
  float lastBluePos = -100.0f, lastYellowPos = -100.0f;
  int lastSweep = 0, edgeDir = 0;
  uint32_t edgeMs = 0, commandMs = 0;
  Pwm previousForward = {0,0};
  bool smoothForward = false, balancing = false;
  float balanceL = 0, balanceR = 0;
  int balancePwm = 0;
  uint32_t balanceMs = 0, directionMs = 0;
  bool changingDirection = false;
  float tcsWindowCm = 0;
  uint32_t tcsWaitUntil = 0;
  uint32_t t0 = 0, routeTime = 0, zoneTime = 0, lostTime = 0, ramp = 0, checkTime = 0;
  bool checking = false, ramping = false, wasPivot = false, braking = false;
  uint32_t brakeMs = 0;
  float settleL = 0, settleR = 0;
  ColorId zone = COL_NONE;
  // [ZONA-03] Zona yang sudah selesai tetap terkunci pada langkah yang sama.
  int lastBlueStep = -1, lastYellowStep = -1;
  bool expectedMarker(const Frame &f) const {
    // Koreksi dari ruas sebelumnya hanya jika robot sudah mendekati ujung.
    if (f.color == COL_YELLOW && cp == 0 && step == CP1-1 && progress(f) < 95.f)
      return false;
    if (f.color == COL_YELLOW && cp == 1 && step == CP2-1 && progress(f) < 18.f)
      return false;
    if (f.color == COL_BLUE && (step == CP1+1 || step == CP2+1) &&
        progress(f) < path[step].cm * .65f) return false;
    if (f.color == COL_YELLOW && lastYellowStep != step && f.pos() - lastYellowPos >= 40.f)
      return (cp == 0 && step >= CP1 - 1 && step <= CP1 + 3) ||
             (cp == 1 && placed && step >= CP2 - 1 && step <= CP2 + 2);
    if (f.color == COL_BLUE && f.pos() - lastBluePos >= 25.f)
      return (cp == 1 && step >= CP1 + 1 && step <= CP1 + 3 && lastBlueStep < 0) ||
             (cp == 2 && step >= CP2 + 1 && step < COUNT && lastBlueStep < CP2);
    return false;
  }
  int event = -1, servo = 0;
  // [RUTE-04] Mulai satu fase. Catat kedua encoder secara terpisah untuk koreksi arah.
  void enter(Phase p, const Frame &f, const char *text) {
    confirmingZero = false;
    if (p != ADVANCE) figWing = false;
    if (p != TURN) figPivot = figDirect = cp2Pivot = false;
    if (p == RETURNING) padStop = PadStop{};
    phase = p;
    t0 = f.ms;
    origin = f.pos();
    left0 = f.l;
    right0 = f.r;
    pivotL0 = f.l;
    pivotR0 = f.r;
    label = text;
    hits = relock = recheckZero = lastSweep = edgeDir = 0;
    rejectedFork = ZERO;
    exitAlign = false;
    checking = braking = false;
    steer.valid = false;
  }
  // [RUTE-05] Kunci gerak sampai operator melakukan RESET.
  Pwm stop(const char *why) {
    phase = HALT;
    label = why;
    return {0, 0};
  }
  // Gangguan navigasi memindahkan kendali ke IR. Servo dan skor hanya
  // diproses lagi saat garis terkunci dan identitas penanda sudah jelas.
  Pwm retry(const Frame &f, const char *reason) {
    if (seekingRed()) redMissed = true;
    returnTurn = arcTurn = holdStep = false;
    side = last < 0 ? -1 : last > 0 ? 1 : dir ? dir : 1;
    if (reversing || retreatActive) reverseLocked = true;
    retreatActive = reversing = probingFork = forkChecking = false;
    rechecking = pendingSkip = pendingCP = markerBridge = startProbe = false;
    zone = COL_NONE;
    resume = FOLLOW;
    segmentLate = true;
    enter(REACQUIRE, f, reason);
    return reacquire(f);
  }
  Pwm reacquire(const Frame &f) {
    if (f.ms != t0 && f.ir.kind == ZERO && ((f.color == COL_BLACK && !triedBlack) ||
        (f.color == COL_WHITE && !reverseLocked && cfg.backSafe))) {
      if (f.color == COL_BLACK) triedBlack = true;
      phase = FOLLOW;
      return loseLine(f);
    }
    if (f.ir.kind == TRACK) {
      lastSweep = 0;
      if (fabsf(f.ir.e) <= 1.5f && neutral(f.color)) {
        if (++relock >= 3) {
          enter(FOLLOW, f, "RELOCK");
          return track(f, fminf(cfg.base, 75.f));
        }
      } else relock = 0;
      Pwm cmd = track(f, fminf(cfg.base, 70.f));
      label = "CARI pusat";
      return cmd;
    }
    relock = 0;
    // Perlebar sapuan setelah satu siklus agar tidak mengulang busur yang sama.
    uint32_t age = f.ms - t0;
    uint32_t width = age < 1600 ? 400 : 650;
    uint32_t elapsed = (age < 1600 ? age : age - 1600) % (4 * width);
    int sign = elapsed < width || elapsed >= 3 * width ? side : -side;
    if (elapsed < 400 && (f.ir.kind == LEFT || f.ir.kind == RIGHT))
      sign = f.ir.kind == LEFT ? -1 : 1;
    return scanDrive(f, sign, 54);
  }
  // [RUTE-06] Roda yang menempuh jarak lebih panjang diperlambat, termasuk saat mundur.
  Pwm straight(const Frame &f, int speed) {
    int diff = int(clip(10 * ((f.l - left0) - (f.r - right0)), -18, 18));
    if (speed < 0)
      diff = -diff;
    return {speed - diff, speed + diff};
  }
  // [RUTE-06B] Sinkronisasi pivot di tempat: jika roda mundur tertinggal/tersangkut
  // lipatan spanduk, PWM-nya otomatis diangkat hingga 130 sementara sisi cepat ditahan.
  Pwm pivotDrive(const Frame &f, int d, int pwm, float l0, float r0) const {
    float imb = (f.l - l0) - (f.r - r0);
    int mL = int(clip(pwm - 14.0f * imb, 42.0f, 130.0f));
    int mR = int(clip(pwm + 14.0f * imb, 42.0f, 130.0f));
    return {d * mL, -d * mR};
  }
  // [RUTE-07] Pisahkan simpang dari pola lebar yang ambigu.
  bool fork(Kind k) const {
    return k == LEFT || k == RIGHT || k == CROSS;
  }
  // [RUTE-08] Tiga pembacaan konsisten. Saat kembali wajib identik.
  bool confirmed(Kind k) {
    if (!fork(k)) {
      hits = 0;
      return false;
    }
    // CROSS dapat menyambung bukti sisi yang sama. Jangan gabungkan LEFT dan RIGHT.
    bool compatible = phase != RETURNING && !retreatActive &&
                      (k == CROSS || candidate == CROSS);
    if (!hits || (k != candidate && !compatible)) {
      candidate = k;
      hits = 1;
    } else {
      if (k != CROSS) candidate = k;
      ++hits;
    }
    return hits >= 3;
  }
  // [RUTE-09] Mulai pivot. Kunci lama harus lepas sebelum garis baru diterima.
  Pwm turn(const Frame &f, int d, bool returning = false, bool fromBack = false) {
    cp2Pivot = phase == ADVANCE && !cfg.lineOnly && !returning && !fromBack &&
               !holdStep && !pendingSkip && cp == 2 && step == CP2+1 && d == -1;
    cp2Sweep = cp2Pivot && f.ir.kind == LEFT ? 1 : 0;
    figPivot = figWing && phase == ADVANCE && !cfg.lineOnly && !returning &&
               !fromBack && step == CP1+3 && cp == 1 && d == 1;
    figPeak = figPivot && f.ir.kind == TRACK ? fmaxf(0.f, f.ir.e) : 0.f;
    figDirect = false;
    dir = d;
    returnTurn = returning;
    arcTurn = returning || fromBack;
    crossedWide = false;
    // Pada step 3 (belokan landai ~35° ujung segitiga), ADVANCE sudah menempatkan IR tepat di garis keluar.
    departed = (!cfg.lineOnly && !returning && !fromBack && step == 3);
    exitEdge = 0;
    enter(TURN, f, "TURN");
    return {0, 0};
  }
  // [RUTE-10] Sesudah belok, naikkan laju bertahap. Cabang objek selesai setelah kembali.
  Pwm exitTurn(const Frame &f) {
    decision = EXIT_OK;
    if (pendingSkip) {
      ++step;
      ++corrections;
      pendingSkip = false;
    }
    bool object = !holdStep && !cfg.lineOnly && !returnTurn && (step == PICK || step == DROP);
    if (!holdStep && !object && !cfg.lineOnly && step < COUNT)
      step++;
    holdStep = freeReturn = false;
    arcTurn = false;
    segmentLate = false;
    route0 = f.pos();
    excluded = 0;
    routeTime = f.ms;
    entry = route0;
    history = true;
    last = (f.ir.kind == TRACK) ? f.ir.e : 0; // Arah keluar bersih sesudah fase rem/settle.
    ramp = f.ms;
    ramping = true;
    if (object && step == PICK && !carrying)
      servo = -1; // pastikan penjepit terbuka saat masuk cabang ungu
    enter(object ? APPROACH : FOLLOW, f, object ? "APPROACH" : "RELOCK");
    return {0, 0};
  }
  // [RUTE-11] Majukan titik putar hingga sumbu roda, lalu belok adaptif + rem lawan arah anti-overshoot.
  bool redMissed = false;
  bool seekingRed() const { return !cfg.lineOnly && step == 5 && !redMissed; }
  Pwm loseLine(const Frame &f) {
    rechecking = false;
    side = (last > 0) - (last < 0);
    lostTime = f.ms;
    lost0 = f.pos();
    lostL0 = f.l;
    lostR0 = f.r;
    wasPivot = reversing = ignoreBackFork = false;
    probeLimit = tcsWindowCm = 0;
    tcsWaitUntil = 0;
    if (reverseLocked) forwardSinceBack = 0;
    bridgeUsed = markerBridge = false;
    resume = phase;
    enter(LOST, f, "ZERO");
    return recover(f);
  }
  Pwm junction(const Frame &f) {
    float d = f.pos() - origin;
    if (phase == ADVANCE) {
      if (f.ms - t0 > 1800)
        return retry(f, "CARI maju simpang");
      if (d < cfg.axle) {
        if (dir == 0 && f.ir.kind == TRACK) {
          last = f.ir.e;
          return steer.track(f.ir.e, true, 75, cfg.trimL, cfg.trimR);
        }
        return straight(f, 70);
      }
      if (f.l <= left0 || f.r <= right0) return stop("STOP encoder simpang");
      turn(f, dir);
      if (dir != 0) return {0, 0};
      d = 0; // jalur lurus melanjutkan kendali pada tick yang sama

    }
    // Run 29/30: pusat garis utama terbaca lagi pada 105/125 ms.
    // Jangan mengaku masuk cabang hanya karena ZERO sesaat di atas T.
    const bool pink = pinkTurn();
    const bool pinkLimit = pink && (d >= DROP_TURN_MAX_CM || f.ms-t0 >= DROP_TURN_MAX_MS);
    // Batas tetap berjalan selama pengereman dan koreksi posisi.
    if (arcTurn && !returnTurn && (d >= RED_ARC_MAX_CM || f.ms - t0 >= 1500))
      return retry(f, "CARI busur merah");
    if (!pink && (f.ms - t0 > 2400 || d > 28)) {
      decision = TURN_LIMIT;
      return retry(f, "CARI belok");
    }
    // Run 20. Setelah batas lurus, hanya TRACK yang masih terlihat boleh
    // dikoreksi. Anggaran terpisah satu kali tanpa mengubah asal atau step.
    if (!dir && (d > 6.f || f.ms - t0 > 800)) {
      if (f.ir.kind != TRACK || d > 10.f || f.ms - t0 > 1200)
        return retry(f, "CARI keluar simpang");
      if (!exitAlign) {
        exitAlign = true;
        exitAlignMs = f.ms;
        exitAlignPos = f.pos();
      }
      if (f.ms - exitAlignMs >= 400 || f.pos() - exitAlignPos >= 4.f)
        return retry(f, "CARI koreksi lurus");
    }
    if (braking) {
      decision = SETTLE_LINE;
      uint32_t bdt = f.ms - brakeMs;
      if (bdt < 15) {
        if (pinkLimit) return {0,0};
        label = "BRAKE";
        return {-dir * 55, dir * 55};
      }
      if (bdt < 50) {
        label = "SETTLE";
        return {0, 0};
      }
      // Tiga frame baru dekat pusat setelah roda tenang. Jangan gunakan suara pra-rem.
      if (!pink && bdt >= 450) return retry(f, "CARI verifikasi belok");
      if (readyAtStart(f.ir)) {
        if (!relock || f.l - settleL > .10f || f.r - settleR > .10f) {
          settleL = f.l;
          settleR = f.r;
          relock = 0;
        }
        if (++relock >= 3) return exitTurn(f);
        label = "VERIFY_TURN";
        return {0, 0};
      }
      relock = 0;
      if (pink) {
        // Satu jendela koreksi hanya bila sisi garis masih terlihat.
        if (pinkLimit || bdt >= 200) {
          decision = DROP_LIMIT;
          label = "WAIT_DROP_LINE";
          return {0,0};
        }
        if (f.ir.kind != TRACK) return {0,0};
      }
      label = "ALIGN_TURN";
      if (bdt < 85) return {0, 0};
      int adjust = f.ir.kind == TRACK ? (f.ir.e > 0 ? 1 : -1)
                                      : (bdt < 200 ? -dir : dir);
      return {adjust * 52, -adjust * 52};
    }
    bool nearCenter = f.ir.kind == TRACK && fabsf(f.ir.e) <= 1.0f;
    // Run 14: bar IR menyapu T lebar langsung ke garis pusat tanpa ZERO.
    if (arcTurn && !returnTurn && f.ir.kind == CROSS) crossedWide = true;
    if (crossedWide && nearCenter && d >= 4.f && f.ms - t0 >= 200) departed = true;
    // Run 27: sayap kiri -> 0000100 -> 0001100 -> 0001000, tanpa ZERO.
    // Hanya simpang terkonfirmasi setelah biru pertama, dengan gerak dua roda
    // dan pergeseran dari kanan ke pusat. Garis tengah statis tidak cukup.
    if (figPivot && !departed && f.ir.kind == TRACK) {
      figPeak = fmaxf(figPeak, f.ir.e);
      if (figPeak >= .5f && figPeak-f.ir.e >= .5f && fabsf(f.ir.e) <= .5f &&
          f.ms-t0 >= FIG_MIN_TURN_MS && d >= FIG_MIN_TURN_CM &&
          f.l-left0 >= .12f && f.r-right0 >= .12f) {
        figDirect = departed = true;
      }
    }
    // Run 32. Setelah CP2 bar dapat menyapu simpang tanpa lepas ke ZERO.
    // Bukti ini hanya mengganti syarat lepas, bukan verifikasi setelah rem.
    bool cp2Center = false;
    if (cp2Pivot && !departed) {
      if (f.ir.kind == LEFT) cp2Sweep = 1;
      else if (cp2Sweep == 1 && f.ir.kind == RIGHT) cp2Sweep = 2;
      else if (cp2Sweep == 2 && f.ir.kind == CROSS) cp2Sweep = 3;
      if (cp2Sweep == 3 && nearCenter &&
          d >= CP2_SWEEP_MIN_CM && d <= CP2_SWEEP_MAX_CM &&
          f.ms-t0 >= CP2_SWEEP_MIN_MS && f.ms-t0 <= CP2_SWEEP_MAX_MS &&
          fminf(f.l-left0, f.r-right0) >= CP2_WHEEL_MIN_CM)
        cp2Center = departed = true;
    }
    float tolerance = dir == 0 ? 1.5f : (relock == 0 ? 1.0f : .5f);
    bool lockOk = f.ir.kind == TRACK && fabsf(f.ir.e) <= tolerance;
    if (pink) {
      // Syarat terpisah dari minimum belok. Simpang lebar dapat langsung
      // menyempit ke garis tujuan tanpa semua bit IR menjadi nol.
      if (!departed) {
        bool away = f.ir.kind == ZERO || fork(f.ir.kind) ||
                    (f.ir.kind == TRACK && !nearCenter);
        hits = (d >= DROP_CLEAR_CM && away) ? hits+1 : 0;
        if (hits >= 2) departed = true;
      }
    } else if (f.ir.kind == ZERO || (f.ir.kind == TRACK && !nearCenter) || dir == 0)
      departed = true;
    uint32_t minTurnMs = (!cfg.lineOnly && !returnTurn && !arcTurn && step == 3) ? 50 : 100;
    // Encoder satu arah membuktikan gerak, bukan sudut. IR tetap wajib dekat pusat.
    bool moved = d >= .25f && f.l > left0 && f.r > right0;
    bool eligible = dir == 0 || (moved && f.ms - t0 >= minTurnMs);
    if (pink) {
      eligible = d >= DROP_TURN_MIN_CM && f.ms-t0 >= DROP_TURN_MIN_MS &&
                 fminf(f.l-left0,f.r-right0) >= DROP_WHEEL_MIN_CM;
    }
    relock = departed && lockOk && eligible ? relock + 1 : 0;
    decision = !departed ? WAIT_DEPART : !eligible ? WAIT_MOVE :
               !lockOk ? WAIT_CENTER : cp2Center ? CP2_CENTER :
               figDirect ? FIG_CENTER : LOCK_LINE;
    if (pink) {
      if (!departed) decision = DROP_CLEAR;
      else if (!eligible) decision = DROP_MOVE;
    }
    if (relock >= (dir ? 2 : 3)) {
      if (!dir) {
        exitTurn(f);
        return track(f, cfg.base * (step < CP1 ? cfg.early : 1));
      }
      relock = 0;
      braking = true;
      brakeMs = f.ms;
      decision = pink ? DROP_LOCK : figDirect ? FIG_CENTER : BRAKE_LINE;
      label = "BRAKE";
      return pinkLimit ? Pwm{0,0} : Pwm{-dir * 55, dir * 55};
    }
    if (pinkLimit) {
      decision = DROP_LIMIT;
      label = "WAIT_DROP_LINE";
      return {0,0};
    }
    if (!dir) {
      if (f.ir.kind == TRACK) {
        last = f.ir.e;
        exitEdge = lockOk ? 0 : (last > 0 ? 1 : -1);
        if (exitAlign) {
          label = "ALIGN_EXIT";
          if (lockOk) return {0, 0};
          return scanDrive(f, last > 0 ? 1 : -1, 54);
        }
        // Hindari satu roda diam dan roda lawan PWM 125 saat bar masih miring.
        if (!lockOk) {
          label = "CURVE_EXIT";
          return last > 0 ? Pwm{88, 36} : Pwm{36, 88};
        }
        label = "VERIFY_STRAIGHT";
        return steer.track(f.ir.e, true, 75, cfg.trimL, cfg.trimR);
      }
      if (f.ir.kind == ZERO) {
        // Simpan TURN sebagai fase asal. Step tetap sama sampai garis terkunci.
        return loseLine(f);
      }
      return straight(f, 70);
    }
    // Perlambatan adaptif begitu garis tujuan menyentuh sayap IR agar tidak overshoot.
    int pwm = 78;
    if (departed && f.ir.kind == TRACK)
      pwm = (fabsf(f.ir.e) > 1.5f) ? 60 : 50;
    if (pink && d >= 4.f && pwm > 64) pwm = 64;
    if (returnTurn || arcTurn) {
      // Belok keluar cabang objek atau AVOID_RED: bias maju (90/-50) menggeser sumbu roda +cfg.axle ke jalur tujuan,
      // disertai kompensasi anti-stall bila roda dalam tertahan lipatan spanduk.
      int fwd = (pwm >= 70) ? 90 : 72;
      int rev = (pwm >= 70) ? 50 : 44;
      float dOuter = (dir > 0) ? (f.l - left0) : (f.r - right0);
      float dInner = (dir > 0) ? (f.r - right0) : (f.l - left0);
      float lag = 0.50f * dOuter - dInner;
      if (lag > 0.5f) {
        rev = int(clip(rev + 18.0f * (lag - 0.5f), float(rev), 115.0f));
        fwd = int(clip(fwd - 8.0f * (lag - 0.5f), 52.0f, float(fwd)));
      }
      // Pada bypass pertahankan komponen maju, juga saat roda dalam tertahan.
      if (!returnTurn && fwd < rev + 12) fwd = rev + 12;
      return dir > 0 ? Pwm{fwd, -rev} : Pwm{-rev, fwd};
    }
    return pivotDrive(f, dir, pwm, left0, right0);
  }
  bool nearMarker() const {
    return !cfg.lineOnly && ((step == CP1 && cp == 0) || (step == CP2 && cp == 1) ||
           (step == CP1+3 && lastBlueStep < 0) || (step == CP2+2 && lastBlueStep < CP2)
           || step >= COUNT);
  }
  // [ZERO-02] Mundur satu kali, paling jauh sampai awal ruas yang diketahui.
  Pwm beginBack(const Frame &f, float requested) {
    knownBack = progress(f);
    unguidedLimit = backLimit = fminf(requested, knownBack);
    // Jangan perpanjang gerak pendek di tepi tikungan atau lewati awal ruas.
    backCeiling = requested <= BACK_EDGE_CM ? backLimit :
                  fminf(progress(f), fminf(BACK_GUIDED_CM, requested + BACK_EXTRA_CM));
    targetFixed = probingFork = forkTried = forkChecking = false;
    reversedCm = 0;
    if (f.color == COL_WHITE && backLimit < .6f)
      backLimit = backCeiling = unguidedLimit = BACK_EDGE_CM;
    if (!cfg.backSafe || reverseLocked || (!history && f.color != COL_WHITE) || backLimit < .6f ||
        (resume != FOLLOW && resume != APPROACH)) {
      enter(SEARCH, f, "SEARCH");
      return {0, 0};
    }
    reversing = false;
    enter(BACK, f, "BRAKE_BACK");
    return {0, 0};
  }
  // COL_COUNT berarti belum ada sampel baru, bukan suara tambahan.
  void observeRetreat(const Frame &f, ColorId sample) {
    if (sample == COL_COUNT) return;
    if (phase == SEARCH) {
      // Saat berputar, hitam hanya memperlambat sapuan, tanpa mengubah arah
      // atau mengulang batas waktu. Abaikan data lama dari langkah mundur.
      if (sample == COL_BLACK && f.color == COL_BLACK) {
        blackConfirmed = true;
        blackMs = f.ms;
      } else if (sample == COL_WHITE && f.color == COL_WHITE) {
        blackConfirmed = false;
      }
      return;
    }
    if (!reversing) return;
    // Pertahankan batas dari lokasi hitam pertama, walau permukaan sudah putih.
    if (blackConfirmed) {
      if (sample == COL_WHITE && f.color == COL_WHITE) {
        blackConfirmed = false;
        blackHits = 0;
      }
      return;
    }
    if (sample != COL_BLACK) {
      blackHits = 0;
      return;
    }
    if (!blackHits || f.ms - blackMs > 80) {
      blackHits = 0;
      blackAt = f.pos() - origin;
    }
    blackMs = f.ms;
    ++blackHits;
    // Kandidat lokal harus didukung voting warna yang sudah ada.
    if (blackHits >= 2 && f.color == COL_BLACK) {
      blackConfirmed = true;
      // Tetapkan satu sasaran saja. Hitam kedua tidak menggeser batas lebih jauh.
      if (!targetFixed) {
        targetFixed = true;
        float skew = fabsf((f.l - left0) - (f.r - right0));
        if (blockMarker || skew > .5f || fmaxf(f.l-left0, f.r-right0) >= backLimit)
          backCeiling = backLimit;
        backLimit = fminf(backCeiling, blackAt + BACK_TCS_TO_IR_CM);
      }
    }
  }
  Pwm backStep(const Frame &f) {
    // Batas perjalanan dan waktu tetap berjalan meski IR bergetar.
    if (!reversing) {
      if (f.ms - t0 < BACK_BRAKE_MS) return {0, 0};
      if (f.ms - t0 > BACK_MAX_MS) return stop("STOP jeda mundur");
      retreatActive = reversing = reverseLocked = true;
      blackHits = 0;
      blackConfirmed = false;
      forwardSinceBack = 0;
      enter(BACK, f, "BACK");
    }
    float dl = f.l - left0, dr = f.r - right0;
    if (blockMarker || fabsf(dl-dr) > .5f) {
      backCeiling = unguidedLimit;
      backLimit = fminf(backLimit, unguidedLimit);
    }
    // Lanjutkan pelan di ruas yang sudah dilalui bila IR masih kosong.
    if (!targetFixed && !blockMarker && history && resume == FOLLOW &&
        f.ir.kind == ZERO && f.color == COL_WHITE && fabsf(dl-dr) <= .5f &&
        fmaxf(dl,dr) >= backLimit && backLimit < 6.f) {
      backLimit = fmaxf(backLimit, fminf(6.f, knownBack));
      backCeiling = backLimit;
    }
    if (fmaxf(dl,dr) >= backLimit) {
      reversing = false;
      enter(SEARCH, f, "SEARCH");
      return {0, 0};
    }
    if (f.ms - t0 >= BACK_MAX_MS) {
      if (fminf(dl, dr) < .1f) return stop("STOP motor mundur macet");
      return retry(f, "CARI batas mundur");
    }
    if (backLimit > unguidedLimit && !targetFixed) {
      label = "BACK_FIND";
      return straight(f, -BACK_HINT_PWM);
    }
    bool hint = blackHits && f.ms - blackMs <= 80;
    if (targetFixed && backLimit > unguidedLimit) {
      label = "BACK_GUIDED";
      return straight(f, -BACK_LINE_PWM);
    }
    label = blackConfirmed ? "BACK_LINE" : hint ? "BACK_HINT" : "BACK";
    return straight(f, -(blackConfirmed ? BACK_LINE_PWM : hint ? BACK_HINT_PWM : BACK_PWM));
  }
  // Geser posisi bar IR sekali bila sapuan menemukan cabang lebar.
  // SEARCH tetap memegang kendali. Tidak memanggil follow/turn atau memulai timer baru.
  Pwm probeFork(const Frame &f) {
    uint32_t elapsed = f.ms - forkMs;
    float dl = f.l - forkL, dr = f.r - forkR;
    if (f.ir.kind != probeKind || f.color != COL_BLACK || blockMarker ||
        fmaxf(dl, dr) >= fminf(FORK_PROBE_CM, reversedCm) ||
        elapsed >= FORK_SETTLE_MS + FORK_PROBE_MS || fabsf(dl-dr) > .7f) {
      probingFork = false;
      lastSweep = hits = 0;
      forkChecking = true;
      forkCheckMs = f.ms;
      label = "FORK_CHECK";
      return {0, 0};
    }
    if (elapsed < FORK_SETTLE_MS) {
      label = "FORK_BRAKE";
      return {0, 0};
    }
    label = "FORK_PROBE";
    int bias = probeKind == LEFT ? -9 : probeKind == RIGHT ? 9 : 0;
    return {58 + bias, 58 - bias};
  }
  // Gunakan acuan encoder baru setiap ganti arah. Batasi kompensasi saat
  // menyapu agar selisih pulsa dari manuver lama tidak menyentak roda.
  Pwm scanDrive(const Frame &f, int sign, int pwm) {
    if (lastSweep != sign) {
      lastSweep = sign;
      pivotL0 = f.l;
      pivotR0 = f.r;
    }
    float skew = (f.l - pivotL0) - (f.r - pivotR0);
    int correction = int(clip(10.f * skew, -10, 10));
    return {sign * (pwm - correction), -sign * (pwm + correction)};
  }
  // Jarak optik + jarak selama dua interval sampel. Kurangi kecepatan
  // bila TCS diperkirakan terlambat. Batas misi dan waktu LOST tetap berlaku.
  int probePwm(const Frame &f, float limit, int normal) {
    uint32_t elapsed = f.ms - lostTime;
    if (elapsed < 25 || !history) return normal;
    float d = f.pos() - lost0;
    float speed = clip(d * 1000.f / elapsed, 0.f, 60.f);
    tcsWindowCm = BACK_TCS_TO_IR_CM + speed * (2.f * EDU_TCS_POLL_US / 1000000.f);
    float margin = limit - tcsWindowCm;
    if (d < .6f || margin >= .6f) return normal;
    return normal - int(clip((.6f - margin) * 10.f, 0.f, 12.f));
  }
  // Run 19. Jangan mengulang konfirmasi sambil diam pada pola yang sudah
  // ditolak. Ikuti sisi sebentar, kemudian sapu kembali tanpa memakan step.
  Pwm scanRejected(const Frame &f) {
    int sign = rejectedFork == LEFT ? -1 : rejectedFork == RIGHT ? 1 :
               (edgeDir ? edgeDir : (side ? side : -1));
    uint32_t age = f.ms - rejectedMs;
    float d = f.pos() - rejectedPos;
    bool toward = age < 260 && d < 4.f;
    if (!toward && (age >= 780 || d >= 11.f)) {
      uint32_t dt = f.ms - t0;
      sign = (side ? side : -1) * ((dt < 380 || dt >= 1140) ? 1 : -1);
    } else if (!toward) sign = -sign;
    label = toward ? "CURVE_SEARCH" : "RESCAN";
    return scanDrive(f, sign, toward ? 54 : 60);
  }
  // [ZERO-01] Satu tenggat sejak garis hilang, walau TCS berganti warna.
  Pwm recover(const Frame &f) {
    if (seekingRed() && (f.pos() - lost0 >= RED_PROBE_CM || f.ms - lostTime >= 1000))
      return retry(f, "CARI merah belum terbaca");
    if (straightLost() && (f.pos() - lost0 >= RED_PROBE_CM || f.ms - lostTime >= 700))
      return retry(f, "CARI verifikasi lurus");
    if (phase == SEARCH && !markerBridge && f.pos() - origin > 26.f)
      return retry(f, "CARI batas sapuan");
    if (phase == LOST && resume == FOLLOW && fabsf(last) >= 2.f &&
        f.ir.kind == TRACK && fabsf(f.ir.e) > 1.5f && f.ms != lostTime) {
      // Setelah merayap terlihat lagi tepi tikungan. Sejajarkan IR sebelum maju.
      enter(SEARCH, f, "ALIGN_LINE");
    }
    if (rejectedFork != f.ir.kind) rejectedFork = ZERO;
    if (f.ir.kind == TRACK) {
      if (probingFork) forkCheckMs = f.ms;
      probingFork = forkChecking = false;
      checking = false;
      hits = 0;
      if (fabsf(f.ir.e) > 1.5f) {
        relock = 0;
        label = "ALIGN_LINE";
        int sign = f.ir.e > 0 ? 1 : -1;
        if (phase == BACK || phase == SEARCH || wasPivot || retreatActive) {
          reversing = false;
          if (phase == BACK) {
            enter(SEARCH, f, "ALIGN_LINE");
            return {0, 0};
          }
          edgeDir = sign;
          edgeMs = f.ms;
          return scanDrive(f, sign, 54);
        }
        return sign > 0 ? Pwm{72, 36} : Pwm{36, 72};
      }
      float relockBase = fmaxf(.75f * cfg.base, 80.0f);
      if (++relock >= 3) {
        if (straightLost()) return exitTurn(f);
        if (retreatActive && pendingCP) {
          cpRestart = f.pos();
          cpRestartMs = f.ms;
          cpSamples = 0;
        }
        bool longLoss = (f.ms - lostTime >= 60);
        retreatActive = reversing = markerBridge = wasPivot = false;
        enter(resume, f, "RELOCK");
        if (longLoss) {
          ramp = f.ms;
          ramping = true;
        }
        return track(f, resume == APPROACH ? 80 : cfg.base * (step < CP1 ? cfg.early : 1));
      }
      label = "RELOCK";
      if (phase == BACK || phase == SEARCH || wasPivot || retreatActive) return {0, 0}; // jangan bolak-balik pada satu kedipan
      return steer.track(f.ir.e, true, relockBase, cfg.trimL, cfg.trimR);
    }
    relock = 0;
    if (straightLost()) {
      // Run pasca V28.9. Hanya gunakan tepi yang benar-benar terlihat
      // sesudah ADVANCE. Pertahankan lintasan lurus ke penanda merah step 4.
      if (exitEdge && !cfg.lineOnly && (step == 6 || (COUNT == 29 && step == 13))) {
        wasPivot = true;
        bool inward = f.pos() - lost0 < 3.5f && f.ms - lostTime < 300;
        int sign = inward ? exitEdge : -exitEdge;
        if (edgeDir && f.ms - edgeMs <= 70) sign = edgeDir;
        label = inward ? "FIND_EXIT" : "RESCAN_EXIT";
        return scanDrive(f, sign, 54);
      }
      // Lurus melintasi simpang. Tahan indeks dan batasi gerak tanpa garis.
      label = "VERIFY_STRAIGHT";
      return straight(f, 60);
    }
    bool passable = !retreatActive && (f.color == COL_BLUE || f.color == COL_YELLOW);
    if (phase == BACK) {
      if (fork(f.ir.kind) || f.ir.kind == CHECK) {
        // Jangan mengonsumsi langkah atau melewati simpang secara mundur.
        reversing = false;
        ignoreBackFork = true;
        enter(SEARCH, f, "SEARCH");
        return {0, 0};
      }
      return backStep(f);
    }
    if (probingFork) return probeFork(f);
    if (forkChecking) {
      // Beri bar IR dan TCS waktu membaca posisi baru sebelum sapuan balik.
      if (f.ms - forkCheckMs < 80) return {0, 0};
      forkChecking = false;
    }
    if (!fork(f.ir.kind) || passable) hits = 0;
    if (fork(f.ir.kind) && !passable && !ignoreBackFork && !retreatActive && !seekingRed()) {
      if (phase == SEARCH && rejectedFork == f.ir.kind)
        return scanRejected(f);
      if (!confirmed(f.ir.kind)) {
        label = "Cek simpang ulang";
        return phase == SEARCH ? Pwm{0,0} : Pwm{45,45};
      }
      // Jangan reset waktu/asal LOST atau SEARCH bila simpang ini ditolak.
      Phase recovery = phase;
      phase = resume;
      hits = 2;
      Pwm command = follow(f);
      if (phase == resume) {
        phase = recovery;
        rechecking = false;
        hits = 0;
        if (recovery == SEARCH) {
          rejectedFork = f.ir.kind;
          rejectedMs = f.ms;
          rejectedPos = f.pos();
          return scanRejected(f);
        }
      }
      return command;
    }
    if (f.ir.kind == CHECK && !passable && !ignoreBackFork && !retreatActive)
      return ambiguous(f);
    checking = false;
    // Penanda lintasan tetap dapat menutupi garis di luar urutan. Lintasi sekali
    // tanpa mengubah skor, checkpoint, indeks rute atau tenggat LOST.
    if (!bridgeUsed && resume == FOLLOW && !seekingRed() && passable && (phase == LOST ||
          (phase == SEARCH && f.ms - t0 <= 200 && f.pos() - origin <= 3.f))) {
      bridgeUsed = markerBridge = true;
      bridgePos = f.pos();
      bridgeMs = f.ms;
      left0 = f.l;
      right0 = f.r;
      steer.valid = false;
    }
    if (markerBridge) {
      if (f.pos() - bridgePos < 4.f && f.ms - bridgeMs < 450) {
        label = "CROSS_MARKER";
        return straight(f, 62);
      }
      markerBridge = false;
      enter(SEARCH, f, "SEARCH");
    }
    if (phase == LOST) {
      float d = f.pos() - lost0;
      // IR kosong + putih: rem, beri TCS satu jendela konfirmasi, lalu mundur.
      if (f.ir.kind == ZERO && f.color == COL_WHITE && !wasPivot) {
        return beginBack(f, fabsf(last) >= 2.f || !history ? BACK_EDGE_CM : BACK_MAX_CM);
      }
      if (f.ir.kind == ZERO && f.color == COL_BLACK && !wasPivot) {
        if (d < GAP_BLACK_CM && f.ms - lostTime < 600) {
          label = "CREEP_BLACK";
          int bias = int(clip(last * 7.f, -16, 16));
          return {62 + bias, 62 - bias};
        }
        triedBlack = true;
        return beginBack(f, BACK_MAX_CM);
      }
      // Satu anggaran per kehilangan garis. Jangan reset saat warna berkedip.
      if (seekingRed()) {
        label = "PROBE_RED";
        return straight(f, probePwm(f, RED_PROBE_CM, 65));
      }
      if (resume == APPROACH) {
        if (d >= 6.f || f.ms - lostTime >= 900) return retry(f, "CARI bantalan tidak terbaca");
        label = "APPROACH_PAD";
        return straight(f, 60);
      }
      // Tanpa riwayat tidak ada bukti lintasan yang boleh ditelusuri mundur.
      if (!history) {
        if (f.color != COL_NONE || d >= 2.f || f.ms - lostTime >= 350)
          return retry(f, "CARI tanpa riwayat");
        label = "GAP";
        return straight(f, 64);
      }
      if (wasPivot) {
        enter(SEARCH, f, "SEARCH");
      } else {
        if (f.color != COL_NONE) return retry(f, "CARI warna saat ZERO");
        float limit = nearMarker() ? GAP_MARKER_CM : GAP_TRANSITION_CM;
        if (!tcsWaitUntil) probeLimit = fmaxf(probeLimit, limit);
        if (d >= probeLimit) {
          // Pada laju tinggi, berhenti di batas sambil menunggu sisa voting.
          // Waktu relatif sejak LOST, tidak pernah diperpanjang oleh noise.
          uint32_t elapsed = f.ms - lostTime;
          if (!tcsWaitUntil && elapsed >= 25 && d > BACK_TCS_TO_IR_CM) {
            tcsWaitUntil = uint32_t(ceilf(elapsed * BACK_TCS_TO_IR_CM / d))
                           + 2 * (EDU_TCS_POLL_US / 1000);
          }
          if (elapsed < tcsWaitUntil && elapsed < 900) {
            label = "WAIT_TCS";
            return {0, 0};
          }
          return beginBack(f, fminf(BACK_MAX_CM,d));
        }
        if (f.ms - lostTime >= 900) return stop("STOP celah tanpa kemajuan");
        float dl = f.l - lostL0, dr = f.r - lostR0;
        if (fabsf(dl - dr) > 1.5f) {
          // Encoder satu arah menghitung sisa gerak tikungan juga.
          // Bila kedua roda bergerak, hentikan maju dan telusuri kembali ruas.
          if (fminf(dl,dr) < .1f) return stop("STOP roda maju timpang");
          return beginBack(f, BACK_MAX_CM);
        }
        label = "GAP";
        return straight(f, probePwm(f, probeLimit, 64));
      }
    }
    // Sapuan simetris 3 tahap: 380 ms sisi awal -> 760 ms sisi lawan -> kembali ke tengah.
    uint32_t dt = f.ms - t0;
    // Sensor tunggal tidak menunjukkan sisi. Arah tetap mengikuti IR terakhir.
    bool fine = retreatActive && blackConfirmed && (dt < 300 || f.ms - blackMs <= 80);
    label = fine ? "SEARCH_LINE" : "SEARCH";
    int initDir = side ? side : -1;
    int sweep = (dt < 380 || dt >= 1140) ? initDir : -initDir;
    // Setelah mundur, sisi hanya menuntun sapuan. Jangan konsumsi simpang.
    if (retreatActive && fork(f.ir.kind) && confirmed(f.ir.kind)) {
      // Hanya di awal sapuan, sesudah benar-benar mundur. Jangan merayap ke
      // arah yang tak dikenal setelah rotasi panjang atau ketika di atas penanda.
      if (!forkTried && !blockMarker && f.color == COL_BLACK &&
          reversedCm >= .8f && dt <= 350 && f.pos() - origin <= 2.5f) {
        probingFork = forkTried = true;
        probeKind = f.ir.kind;
        forkL = f.l;
        forkR = f.r;
        forkMs = f.ms;
        return probeFork(f);
      }
      if (forkTried && f.ir.kind == probeKind && hits >= 30 && f.ms - forkMs >= 900)
        return retry(f, "CARI simpang tanpa pusat");
      if (!forkTried && f.ir.kind != CROSS && hits < 30) {
        label = "ALIGN_FORK";
        sweep = f.ir.kind == LEFT ? -1 : 1;
        fine = true;
      }
    }
    if (forkTried && probeKind != CROSS && f.ms - forkCheckMs < 300 &&
        !probingFork && !forkChecking && f.ir.kind == probeKind) {
      sweep = probeKind == LEFT ? 1 : -1;
      fine = true;
      label = "FORK_RESCAN";
    }
    // Pertahankan arah ketika sensor tepi berkedip menjadi ZERO sesaat.
    if (f.ir.kind == ZERO && edgeDir && f.ms - edgeMs <= 70)
      return scanDrive(f, edgeDir, 54);
    return scanDrive(f, sweep, fine ? BACK_HINT_PWM : 70);
  }
  Phase resume = FOLLOW;
  // [IR-05] Perlambat sebentar untuk pola yang tidak dapat ditafsirkan.
  Pwm ambiguous(const Frame &f) {
    if (!checking) {
      checking = true;
      checkTime = f.ms;
    }
    label = "CHECK";
    if (f.ms - checkTime >= 600)
      return retry(f, "CARI CHECK");
    return {56, 56};
  }
  // [OBJEK-01] Koreksi bertanda dari posisi berhenti, lalu satu perintah servo.
  Pwm objectStep(const Frame &f) {
    float d = f.pos() - origin;
    if (phase == ALIGN) {
      float delta = cfg.target - cfg.jaw;
      if (f.ms - t0 > 1800 || fabsf(delta) > 8)
        return stop("STOP posisi jepit");
      if (d < fabsf(delta))
        return straight(f, delta > 0 ? 65 : -65);
      travel += delta > 0 ? d : -d;
      if (travel <= 0)
        return retry(f, "CARI jarak objek");
      servo = pickCommand ? 1 : -1;
      enter(GRIP, f, "GRIP");
      return {0, 0};
    }
    if (phase == GRIP) {
      if (f.ms - t0 < cfg.servoMs)
        return {0, 0};
      bool hadObject = carrying;
      carrying = pickCommand;
      if (!carrying && hadObject) placed = true;
      event = carrying ? EVT_PICK : hadObject ? EVT_PLACE : -1;
      white = false;
      enter(RETURNING, f, "RETURN");
      return {0, 0};
    }
    // [OBJEK-02] Run 21/22: T terlihat pada 18,2--19,7 cm dari GRIP.
    // Patokan hanya pulsa sesudah servo selesai, tanpa jarak SEARCH masuk.
    float dl = f.l - left0, dr = f.r - right0;
    // Pisahkan pulsa selama mundur, selama koreksi maju dan selama diam.
    // Kunci batas sekali tercapai, termasuk ketika sedang konfirmasi T.
    PadStop &p = padStop;
    if (!p.limited) {
      if (fabsf(dl-dr) > 1.5f) return stop("STOP roda kembali timpang");
      if (fmaxf(dl,dr) >= PAD_RETURN_LIMIT_CM || f.ms-t0 >= 4200) {
        p.limited = true;
        p.mark(f);
      }
    }
    if (p.limited) {
      float a = f.l-p.l, b = f.r-p.r;
      if (p.moving) {
        if (fabsf(a-b) > .7f) return stop("STOP roda koreksi timpang");
        if (f.ir.kind != RIGHT || fmaxf(a,b) >= PAD_REALIGN_CM ||
            f.ms-p.since >= PAD_REALIGN_MS) {
          p.moving = false;
          p.mark(f); // referensi baru setelah perintah maju berakhir
        }
      } else if (fmaxf(a,b) > PAD_HOLD_DRIFT_CM) {
        decision = PAD_DRIFT;
        return stop("STOP pulsa saat diam");
      }
    }
    bool mapped = !freeReturn || step == (pickCommand ? PICK : DROP);
    int out = mapped ? (step == PICK ? 1 : -1) : (pickCommand ? 1 : -1);
    Kind wing = out > 0 ? RIGHT : LEFT;
    bool atFork = fork(f.ir.kind);
    // Di luar peta, pertahankan pilihan sisi aktual dan jangan majukan step.
    if (!mapped && atFork && f.ir.kind != CROSS) out = f.ir.kind == LEFT ? -1 : 1;
    bool possible = d >= (mapped ? 10.f : 4.5f) &&
                    (f.color == COL_WHITE || d >= 6.f) && atFork &&
                    (!mapped || f.ir.kind == wing || f.ir.kind == CROSS);
    if (f.ir.kind != RIGHT) p.rightHits = 0;
    if (possible) {
      decision = PAD_FORK;
      // Rem mulai sampel pertama. CROSS dan sayap tujuan boleh bergantian.
      if (mapped ? ++hits >= 3 : confirmed(f.ir.kind)) {
        // Run 22 masuk dari REACQUIRE sehingga freeReturn aktif. Hanya
        // pulihkan indeks bila warna, langkah, jarak dan arah T sesuai.
        holdStep = freeReturn && !(mapped && d >= 12.f);
        return turn(f, out, true);
      }
      label = "RETURN_CONFIRM";
      return {0, 0};
    }
    hits = 0;
    if (p.limited) {
      decision = PAD_LIMIT;
      // Run 28: CROSS dapat menyusul sesudah 15 ms. Run 34: hanya
      // sayap kanan. Tunggu rem, lalu geser maju pendek ke sisi terbaca.
      // Sesudah itu tetap wajib LEFT/CROSS tiga kali untuk keluar ke kiri.
      uint32_t age = f.ms-p.since;
      if (!p.adjusted && mapped && step == DROP && placed && !pickCommand &&
          !cfg.lineOnly && f.ir.kind == RIGHT && fminf(dl,dr) >= 18.f &&
          f.ms-t0 < 4200 && age <= PAD_START_MAX_MS) {
        if (!p.rightHits) p.rightSince = f.ms;
        if (p.rightHits < 3) ++p.rightHits;
        if (p.rightHits >= 3 && f.ms-p.rightSince >= PAD_BRAKE_MS &&
            fmaxf(f.l-p.l,f.r-p.r) < .5f) {
          p.adjusted = p.moving = true;
          p.mark(f);
        }
      }
      if (p.moving) {
        decision = PAD_REALIGN;
        label = "PAD_REALIGN";
        return {54,43};
      }
      label = atFork && !p.adjusted && age < PAD_BRAKE_MS ? "FORK_SETTLE" : "WAIT_FORK";
      return {0, 0};
    }
    // Sayap berlawanan bisa mendahului CROSS beberapa tick.
    bool slow = d >= 12.f || atFork;
    label = slow ? "RETURN_SLOW" : "RETURN";
    if (mapped && step == DROP && d >= 18.f && atFork)
      return straight(f, -43);
    return straight(f, slow ? -48 : -65);
  }

  // [OBJEK-03] Hanya untuk keluar sesudah RETURNING. Tidak memanggil
  // SEARCH atau retry dari sini. Busur utama satu arah dan dibatasi.
  Pwm objectExit(const Frame &f) {
    decision = PAD_EXIT;
    uint32_t age = f.ms - t0;
    float dl = f.l - left0, dr = f.r - right0;
    float d = (dl + dr) * .5f;
    if (age < 60) {
      label = "RETURN_SETTLE";
      return {0, 0};
    }
    // Run 21/22: sayap langsung menyempit ke e=0,5 atau 1 tanpa ZERO.
    bool center = readyAtStart(f.ir);
    bool moved = age >= 200 && d >= 3.5f && fminf(dl, dr) >= .5f;
    if (!braking) {
      relock = moved && center ? relock + 1 : 0;
      if (relock >= 2 || d >= 8.f || age >= 1100) {
        braking = true;
        brakeMs = f.ms;
        relock = 0;
        label = "RETURN_BRAKE";
        return {0, 0};
      }
      // Kompensasi roda dalam serupa V28.17, dengan laju lebih rendah
      // begitu mendekati bagian garis keluar.
      int outer = d < 3.f ? 78 : 62, inner = d < 3.f ? 47 : 42;
      float lag = dir > 0 ? .5f * dl - dr : .5f * dr - dl;
      if (lag > .5f) {
        inner = int(clip(inner + 20.f * (lag - .5f), inner, 85));
        outer = int(clip(outer - 8.f * (lag - .5f), 52, outer));
      }
      label = "RETURN_TURN";
      return dir > 0 ? Pwm{outer, -inner} : Pwm{-inner, outer};
    }
    uint32_t wait = f.ms - brakeMs;
    if (wait < 50) return {0, 0};
    if (moved && center) {
      // Tiga pembacaan baru setelah roda tenang, baru lanjut ke misi berikutnya.
      if (!relock || f.l - settleL > .10f || f.r - settleR > .10f) {
        settleL = f.l;
        settleR = f.r;
        relock = 0;
      }
      if (++relock >= 3) return exitTurn(f);
      label = "VERIFY_EXIT";
      return {0, 0};
    }
    relock = 0;
    // Bila garis masih tampak sesudah terlewat, koreksi singkat ke arah
    // sebaliknya. Tanpa bukti garis jangan berputar lagi.
    if (moved && f.ir.kind == TRACK && f.ir.e * dir < -1.f &&
        wait < 180 && d < 9.f && age < 1250) {
      label = "RETURN_TRIM";
      return {-dir * 46, dir * 46};
    }
    label = "WAIT_EXIT";
    return {0, 0};
  }
  // [MERAH-01] Rem dahulu. Mundur hanya pada ruas masuk yang diketahui.
  Pwm avoid(const Frame &f) {
    if (f.ms - t0 < 100)
      return {0, 0};
    if (fabsf((f.l - left0) - (f.r - right0)) > 3.0f)
      return stop("STOP roda mundur timpang");
    if (f.ms - t0 > 3500 || f.pos() - origin > redLimit)
      return retry(f, "CARI merah");
    if (f.color == COL_RED)
      redClear = false;
    if (neutral(f.color) || (f.color == COL_NONE && f.pos() - origin >= RED_BACK_MIN_CM))
      redClear = true;
    // Tiga pembacaan simpang yang konsisten sesudah meninggalkan merah.
    float back = f.pos() - origin;
    float minBack = redJunction < 0 ? RED_BACK_MIN_CM :
                    fmaxf(RED_BACK_MIN_CM, origin - redJunction - 3.0f);
    if (redClear && back >= minBack && fork(f.ir.kind)) {
      if (seekingRed() && f.ir.kind == LEFT && redJunction >= 0 && back < origin - redJunction) {
        hits = 0;
        return straight(f, -55);
      }
      if (confirmed(f.ir.kind)) {
        int out = candidate == LEFT ? -1 : candidate == RIGHT ? 1 :
                  step < COUNT && path[step].dir < 0 ? -1 : 1;
        holdStep = !seekingRed() || out != path[5].dir;
        if (holdStep && seekingRed()) redMissed = true;
        return turn(f, out, false, true);
      }
      label = "AVOID_ALIGN";
      return straight(f, -55);
    }
    hits = 0;
    label = "AVOID_RED";
    return straight(f, -70);
  }
  // [ZONA-01] Hanya hitam atau putih yang stabil membuktikan keluar zona.
  bool neutral(ColorId c) const {
    return c == COL_BLACK || c == COL_WHITE;
  }
  // Skor saat masuk. Hanya penanda yang cocok dengan peta boleh mengoreksi langkah.
  Pwm marker(const Frame &f) {
    if (zone == COL_NONE) {
      rechecking = false;
      zoneMapped = expectedMarker(f);
      if (f.color == COL_YELLOW && !yellowLocked) {
        yellowLocked = true;
        if (cp < 2) {
          ++cp;
          event = EVT_CP;
          lastYellowPos = f.pos();
          if (zoneMapped) anchor(f, cp == 1 ? CP1 : CP2);
        }
      }
      if (f.color == COL_BLUE && !blueLocked) {
        // Buka lagi lintasan fisik setelah keluar zona, tetapi berikan
        // skor hanya sekali per bagian arena selama satu run.
        blueLocked = true;
        uint8_t area = cp >= 2 || step >= CP2 ? 2 : cp == 1 || step >= CP1+1 ? 1 : 0;
        uint8_t mask = uint8_t(1U << area);
        if (!(blueAwards & mask) && bonus < 2) {
          blueAwards |= mask;
          ++bonus;
          event = EVT_BONUS;
        } else {
          zoneMapped = false;
          decision = BLUE_REPEAT;
        }
        lastBluePos = f.pos();
      }
      zone = f.color;
      zone0 = f.pos();
      zoneTime = f.ms;
      zoneL = f.l;
      zoneR = f.r;
      if (phase != FOLLOW) enter(FOLLOW, f, "Zona");
    }
    float d = f.pos() - zone0;
    if (f.ir.kind == ZERO && !neutral(f.color) &&
        (d > 7.5f || f.ms - zoneTime > 1000))
      return retry(f, "CARI garis hilang di zona");
    if (d > 26 || f.ms - zoneTime > 4000) {
      zone = COL_NONE;
      return retry(f, "CARI zona terlalu panjang");
    }
    if (neutral(f.color) && d >= 2) {
      if (zoneMapped) {
        if (zone == COL_BLUE) {
          anchor(f, cp == 1 ? CP1+3 : CP2+2);
          lastBlueStep = step;
        } else lastYellowStep = step;
      }
      zone = COL_NONE;
      return follow(f);
    }
    if (f.color != COL_NONE && !neutral(f.color) && f.color != zone)
      return retry(f, "CARI konflik zona");
    if (f.ir.kind == TRACK) {
      zoneL = f.l;
      zoneR = f.r;
      return track(f, zone == COL_BLUE ? 95 : 85);
    }
    steer.valid = false;
    if (f.ir.kind == CHECK)
      return ambiguous(f);
    checking = false;
    if (zone == COL_YELLOW && zoneMapped && d >= 3.f && fork(f.ir.kind))
      return follow(f);
    label = zone == COL_BLUE ? "TAKE_BLUE" : "CP";
    // Pertahankan arah lengkung saat melewati stiker biru angka 8; matikan koreksi lurus agar tidak meniadakan curveBias.
    int curveBias = (zone == COL_BLUE && fabsf(last) >= 1.0f)
                        ? int(clip(9.0f * last, -18.0f, 18.0f))
                        : 0;
    int correction = curveBias ? 0 : int(clip(10 * ((f.l - zoneL) - (f.r - zoneR)), -15, 15));
    return {70 + curveBias - correction, 70 - curveBias + correction};
  }
  // [IR-06] Perbarui riwayat hanya dari TRACK dan batasi laju pendekatan.
  Pwm track(const Frame &f, float base) {
    checking = false;
    hits = 0;
    history = true;
    last = f.ir.e;
    if (ramping) {
      float k = clip((f.ms - ramp) / 150.f, 0, 1);
      base *= .85f + .15f * k;
      ramping = k < 1;
    }
    label = phase == APPROACH    ? "APPROACH"
            : zone == COL_BLUE   ? "TAKE_BLUE"
            : zone == COL_YELLOW ? "CP"
                                 : "TRACK";
    bool adaptive = phase == FOLLOW && zone == COL_NONE && !startProbe;
    if (adaptive && segmentLate) {
      label = "TRACK_LATE";
      base = fminf(base, float(LATE_TRACK_BASE));
    }
    // Kurangi laju maju, bukan arah kemudi, sesudah pusat angka 8.
    // Batas berlaku juga setelah relock singkat pada ruas yang sama.
    if (adaptive && figureEntry() && progress(f) < FIG_ENTRY_CM) {
      float k = clip((progress(f)-4.f)/(FIG_ENTRY_CM-4.f), 0.f, 1.f);
      base *= .80f + .20f*k;
      decision = FIG_SLOW;
    }
    Pwm p = steer.track(last, true, base, cfg.trimL, cfg.trimR, adaptive);
    if (!cfg.lineOnly && phase == APPROACH && (step == PICK || step == DROP) &&
        fabsf(last) >= 1.5f && zone == COL_NONE) {
      // APPROACH 88/8 -> 76/25. Sisakan beda yang lebih besar di tepi.
      int diff = fabsf(last) >= 2.f ? 64 : 51;
      int top = int(fminf(88, fmaxf(p.l,p.r)));
      int low = int(fminf(top, fmaxf(fminf(p.l,p.r), 25)));
      top = int(fminf(top, low+diff));
      p = p.l > p.r ? Pwm{top,low} : Pwm{low,top};
      decision = PAD_STEER;
    } else if (adaptive && !cfg.lineOnly && (step==3 || step==4 || (step==DROP && !toPink())) &&
               fabsf(last) >= 1.5f && fmaxf(p.l,p.r)>112) {
      // Pertahankan rasio roda, redam laju roda luar tanpa memaksa
      // roda dalam melawan belokan tajam.
      float k = 112.f / fmaxf(p.l,p.r);
      p = {int(nearbyintf(p.l*k)),int(nearbyintf(p.r*k))};
      decision = SOFT_CURVE;
    }
    if (zone != COL_NONE || phase == APPROACH) {
      int lim = (zone == COL_BLUE) ? 125 : 100;
      p.l = int(clip(p.l, 0, lim));
      p.r = int(clip(p.r, 0, lim));
    }
    return p;
  }
  // [RUTE-12] Periksa arah, urutan, serta jarak sebelum mengonsumsi langkah.
  Pwm follow(const Frame &f) {
    Kind k = f.ir.kind;
    float d = progress(f);
    // [RUTE-14] Saat datang miring ke simpang T/cabang, beri ruang recheck 450 ms / 5 cm
    // agar sayap sisi lawan tidak langsung memicu STOP arah simpang sebelum CROSS terbaca.
    // Jembatani kedipan pendek hanya setelah TRACK lambat di ruas ini.
    // Satu jendela per kehilangan, tanpa mereset odometri atau langkah.
    if (k == ZERO && f.color == COL_WHITE && !cfg.lineOnly && !rechecking && !checking && !hits &&
        !startProbe && !retreatActive && !markerBridge && zone == COL_NONE &&
        ((phase==FOLLOW && (step==3 || step==4 || (step==DROP && !toPink()))) ||
         (phase==APPROACH && (step==PICK || step==DROP) && f.pos()-entry<12.f)) &&
        (confirmingZero || (history && smoothForward && steer.valid &&
          previousForward.l>0 && previousForward.r>0 &&
          previousForward.l+previousForward.r<=190 && f.ms-commandMs<=15))) {
      if (!confirmingZero) {
        confirmingZero=true; zeroSince=f.ms; zeroPos=f.pos();
      }
      if (f.ms-zeroSince < ZERO_CONFIRM_MS && f.pos()-zeroPos < .38f) {
        label = "CHECK_ZERO";
        decision = CHECK_ZERO;
        int bias = int(clip(8.f*last,-16,16));
        return {54+bias,54-bias};
      }
    }
    if (k == ZERO && (f.color == COL_NONE || f.color == COL_WHITE)) return loseLine(f);
    if (seekingRed() && k != TRACK && k != ZERO) {
      hits = 0;
      label = "PROBE_RED";
      return straight(f, 60);
    }
    if (rechecking) {
      int wantDir = (step < COUNT) ? path[step].dir : 0;
      Kind expected = wantDir < 0 ? LEFT : RIGHT;
      Kind wrong    = wantDir < 0 ? RIGHT : LEFT;
      normalHits = k == TRACK ? normalHits + 1 : 0;
      recheckZero = k == ZERO ? recheckZero + 1 : 0;
      if (normalHits >= 3) {
        rechecking = false;
        hits = recheckZero = 0;
        ramp = f.ms;
        ramping = true;
      } else if (recheckZero >= 3) {
        // Garis berakhir di depan = tikungan siku 90°, bukan simpang T. Langsung pivot ke arah tikungan.
        rechecking = false;
        hits = recheckZero = 0;
        last = recheckWrongDir * 2.0f;
        return loseLine(f);
      } else if (f.ms - recheckMs >= 450 || f.pos() - recheckCm >= 5.0f) {
        return retry(f, "CARI arah simpang - cek segitiga");
      } else if (k == expected || k == CROSS) {
        if (!confirmed(k)) return {45, 45};
        rechecking = false;
        recheckZero = 0;
        hits = 2; // konfirmasi ketiga diproses oleh alur simpang di bawah
      } else {
        hits = 0;
        label = "Cek ulang arah simpang";
        if (k == wrong) return {50, 50};
        return {40, 40};
      }
    }
    if (k == TRACK)
      return track(f, phase == APPROACH ? 80 : cfg.base * (step < CP1 ? cfg.early : 1));
    steer.valid = false;
    if (!fork(k))
      hits = 0;
    if (k == CHECK)
      return ambiguous(f);
    checking = false;
    if (k == ZERO) {
      if (!history && f.color != COL_WHITE && f.color != COL_BLACK) return retry(f, "CARI tanpa riwayat");
      return loseLine(f);
    }
    if (!confirmed(k)) {
      label = "Cek simpang";
      if (phase == FOLLOW && zone == COL_NONE && smoothForward && !rechecking) {
        // Frame pertama mempertahankan arah. Frame kedua menuju laju ADVANCE.
        int slow = hits == 1 ? 6 : 12;
        return {int(clip(previousForward.l - slow, 42, 125)),
                int(clip(previousForward.r - slow, 42, 125))};
      }
      return {45, 45};
    }
    // Sisi yang konsisten lebih spesifik daripada satu frame CROSS.
    if (k == CROSS && candidate != CROSS) k = candidate;
    if (phase == APPROACH) {
      // Dekat ujung cabang objek (>= 9 cm), bantalan warna / bayangan objek bisa memicu IR:
      // terus maju lurus pelan agar TCS menyentuh warna ungu/pink.
      if (f.pos() - entry >= 9.0f) {
        hits = 0;
        label = "APPROACH_PAD";
        return straight(f, 58);
      }
      return retry(f, "CARI simpang objek");
    }
    figWing = false;
    figPeak = 0;
    if (cfg.lineOnly || step >= COUNT)
      dir = k == LEFT ? -1 : k == RIGHT ? 1 : 0;
    else {
      // Satu simpang lurus mungkin tidak terbaca. Koreksi hanya saat
      // jarak gabungan dan sisi cabang berikutnya sama-sama cocok.
      if (step == 6 || (COUNT == 29 && step == 13)) {
        float combined = path[step].cm + path[step+1].cm;
        Kind nextSide = path[step+1].dir < 0 ? LEFT : RIGHT;
        if (d >= combined - 5 && d <= combined + 10 && k == nextSide) {
          pendingSkip = true;
        }
      }
      Way w = path[step + (pendingSkip ? 1 : 0)];
      dir = w.dir;
      // Simpang terlalu dini (< 3 cm) diabaikan agar noise pasca-belok tidak memicu HALT;
      // ruas panjang berkelok juga dijaga agar tikungan tengah tidak mengonsumsi siku ujung.
      bool partial = startId && step == startSteps[startId] && route0 == 0;
      float earliest = partial || step == CP1 || step == CP2 || lastBlueStep == step
                         ? 3.f : fmaxf(3.f, w.cm * .45f - 3.f);
      if (d < earliest) {
        hits = 0;
        label = "Abaikan simpang dini";
        return {45, 45};
      }
      if (step == CP1 - 1 && d < 95.0f) {
        hits = 0;
        label = "Abaikan lengkung kelok";
        return {55, 55};
      }
      if (COUNT == 29 && step == 18 && d < 60.0f) {
        hits = 0;
        label = "Abaikan tekukan tumpul";
        return {55, 55};
      }
      if ((step == CP1 && cp < 1 && d < 38.0f) || (step == CP2 && cp < 2 && d < 22.0f)) {
        hits = 0;
        label = "Abaikan simpang pra-CP";
        return {55, 55};
      }
      // CP terlewat tidak diberi skor. Validasi sisi dan belokan tetap wajib.
      // Pada step 3 (ujung kanan segitiga '>'), kaki bawah masuk dari RIGHT sementara keluar ke LEFT.
      // Pada keluar angka 8 (6..26 cm pasca Biru 1), potongan sisi luar bisa membaca LEFT sementara arah keluar adalah RIGHT.
      bool fig8WestExit = (step == CP1 + 3 && bonus >= 1 &&
                           (f.pos() - lastBluePos >= 6.0f) &&
                           (f.pos() - lastBluePos <= 26.0f));
      figWing = fig8WestExit && cp == 1 && lastBlueStep == step && k == LEFT;
      if (figWing) decision = FIG_WING;
      if (step != 3 && !fig8WestExit && ((dir < 0 && k == RIGHT) || (dir > 0 && k == LEFT))) {
        rechecking = true;
        recheckMs = f.ms;
        recheckCm = f.pos();
        recheckWrongDir = (k == LEFT) ? -1 : 1;
        normalHits = hits = recheckZero = 0;
        label = "Cek ulang arah simpang";
        return {45, 45};
      }
    }
    if (!cfg.lineOnly && step == 4) redJunction = f.pos();
    enter(ADVANCE, f, "ADVANCE");
    return junction(f);
  }
  // Koreksi encoder hanya di garis lurus. Encoder satu arah tidak boleh
  // membawa pulsa pivot atau mundur ke jendela pengukuran berikutnya.
  void balance(const Frame &f, Pwm &p, bool active) {
    if (!active) {
      balancing = false;
      balancePwm = 0;
      return;
    }
    uint32_t dt = f.ms - balanceMs;
    if (!balancing || dt >= BALANCE_MS) {
      float dl = f.l - balanceL, dr = f.r - balanceR;
      if (balancing && dt <= 100 && dl > 0 && dr > 0 && dl + dr >= .4f) {
        float mismatch = (dl - dr) / (dl + dr);
        balancePwm = int(nearbyintf(clip(.5f * balancePwm + 26.f * mismatch, -8, 8)));
      } else balancePwm = 0;
      balanceL = f.l;
      balanceR = f.r;
      balanceMs = f.ms;
      balancing = true;
    }
    p.l = int(clip(p.l - balancePwm, 0, 255));
    p.r = int(clip(p.r + balancePwm, 0, 255));
  }
  // [MISI-01] Keputusan misi hanya sekali. Penghalusan tidak menunda STOP.
  Pwm tick(const Frame &f, bool fault = false, ColorId freshSample = COL_COUNT) {
    Pwm p = decide(f, fault, freshSample);
    uint32_t dt = f.ms - commandMs;
    bool forward = p.l >= 0 && p.r >= 0 && (p.l || p.r);
    bool normal = !startProbe && !markerBridge && !retreatActive &&
                  !(phase == LOST && wasPivot) && zone == COL_NONE &&
                  (!seekingRed() || f.ir.kind == TRACK);
    bool tracking = f.ir.kind == TRACK && (phase == APPROACH || phase == FOLLOW) &&
                    !startProbe && !retreatActive;
    bool flow = forward && (tracking || (normal &&
                (phase == FOLLOW || (phase == LOST && resume == FOLLOW) ||
                 (phase == ADVANCE && dir == 0))));
    balance(f, p, flow && normal && phase == FOLLOW && !rechecking && f.ir.kind == TRACK &&
            fabsf(f.ir.e) <= .5f && fabsf(steer.E) <= .5f && !ramping &&
            abs(p.l - p.r) <= 18 && dt <= 25);
    if (flow && smoothForward && dt <= 25) {
      int change = int(clip(dt * (DRIVE_STEP_PWM / 5.f), 8, 60));
      // Saat tepi hilang jangan terus meminta roda luar melaju pada PWM tikungan.
      if (phase == LOST && f.ir.kind == ZERO && fabsf(last) >= 2 &&
          abs(previousForward.l-previousForward.r) > 60)
        change = int(clip(3.f*change, 24, 90));
      int dl = p.l - previousForward.l, dr = p.r - previousForward.r;
      float peak = fmaxf(fabsf(dl), fabsf(dr));
      if (peak > change) {
        float k = change / peak;
        p.l = previousForward.l + int(nearbyintf(dl * k));
        p.r = previousForward.r + int(nearbyintf(dr * k));
      }
    }
    // Saat hanya TCS melihat garis, hentikan ramp kecepatan lintasan.
    if (phase == LOST && f.ir.kind == ZERO && f.color == COL_BLACK && forward &&
        resume != TURN && !markerBridge) {
      p.l = int(clip(p.l, 0, 78));
      p.r = int(clip(p.r, 0, 78));
    }
    // Batas kecepatan di bantalan dan zona selalu mengalahkan ramp.
    if (flow && (phase == APPROACH || zone != COL_NONE)) {
      int limit = zone == COL_BLUE ? 125 : 100;
      p.l = int(clip(p.l, 0, limit));
      p.r = int(clip(p.r, 0, limit));
    }
    // Nolkan kedua roda sebelum membalik polaritas, termasuk counter-brake.
    // Jangan antrekan perintah lama. Baca keputusan baru sesudah jeda.
    if (previousForward.l * p.l < 0 || previousForward.r * p.r < 0) {
      directionMs = f.ms;
      changingDirection = true;
    }
    if (changingDirection && f.ms - directionMs < DIR_PAUSE_MS) {
      p = {0,0};
      flow = false;
    } else changingDirection = false;
    smoothForward = flow;
    previousForward = p;
    commandMs = f.ms;
    return p;
  }
  void cancelRecovery() {
    retreatActive = reversing = probingFork = forkChecking = false;
    rechecking = pendingSkip = pendingCP = markerBridge = startProbe = false;
    blockMarker = returnTurn = arcTurn = holdStep = false;
    zone = COL_NONE;
    resume = FOLLOW;
  }
  Pwm decide(const Frame &f, bool fault, ColorId freshSample) {
    event = -1;
    servo = 0;
    decision = NAV_NORMAL;
    if (f.ir.kind != ZERO || f.color != COL_WHITE) confirmingZero = false;
    if (phase == DONE || phase == HALT)
      return {0, 0};
    if (fault)
      return stop("STOP sensor atau encoder");
    // stableColor() sudah memvalidasi hijau. Berlaku juga saat manuver.
    if (f.color == COL_GREEN) {
      phase = DONE;
      label = "FINISH";
      event = EVT_FINISH;
      return {0, 0};
    }
    float delta = fmaxf(0.f, f.pos() - previousOdo);
    if (phase == REACQUIRE && lastSweep) excluded += delta;
    // Hanya jarak maju di garis netral yang membuka penanda lagi.
    if (phase == FOLLOW && f.ir.kind == TRACK && neutral(f.color) &&
        previousForward.l >= 0 && previousForward.r >= 0) {
      clearRun += delta;
      if (clearRun >= 6.f) {
        redLocked = padLocked = blueLocked = yellowLocked = false;
        padPassUsed = false;
        triedBlack = false;
      }
    } else if (!neutral(f.color) && f.color != COL_NONE) clearRun = 0;
    if (phase == AVOID || phase == RETURNING) excluded += 2.f * delta;
    if (phase == BACK) {
      if (reversing) reversedCm = fminf(f.l - left0, f.r - right0);
      // Pulsa selalu positif. Kurangi dua kali supaya mundur mengurangi progres.
      excluded += reversing ? 2.f * delta : delta;
    } else if ((phase == SEARCH || (phase == LOST && wasPivot)) && !markerBridge && !probingFork) {
      excluded += delta;
    }
    previousOdo = f.pos();
    if (reverseLocked && phase == FOLLOW && f.ir.kind == TRACK) {
      forwardSinceBack += delta;
      if (forwardSinceBack >= BACK_REARM_CM) reverseLocked = false;
    }
    // Hijau dan fault sudah diperiksa. Selesaikan aksi yang sudah terkunci.
    if (retreatActive && reversing && fabsf((f.l-left0) - (f.r-right0)) > 1.2f)
      return stop("STOP roda mundur timpang");
    if (phase == TURN && returnTurn) return objectExit(f);
    if (phase == AVOID) return avoid(f);
    if (phase == ALIGN || phase == GRIP || phase == RETURNING) return objectStep(f);
    if (!cfg.lineOnly && f.color == COL_RED && !redLocked) {
      if (step == 4 && dir == 0 && (phase == ADVANCE || phase == TURN || straightLost()))
        exitTurn(f);
      bool mapped = seekingRed();
      if (!mapped) redJunction = -1;
      float toT = redJunction >= 0 ? f.pos() - redJunction : progress(f);
      redLimit = mapped ? clip(toT + 5.f, 14.f, 30.f) : 30.f;
      redLocked = true;
      cancelRecovery();
      redClear = false;
      event = EVT_RED_CHECK;
      enter(AVOID, f, "CEK_MERAH");
      return avoid(f);
    }
    // Wewenang servo mengikuti status barang, terlepas dari indeks ruas.
    bool pad = !cfg.lineOnly && (f.color == COL_PURPLE || f.color == COL_PINK);
    bool validPad = pad && !placed && (f.color == COL_PINK ? carrying : !carrying);
    if (validPad && (!padLocked || pickCommand != (f.color == COL_PURPLE))) {
      pickCommand = f.color == COL_PURPLE;
      padLocked = true;
      bool branch = phase == APPROACH ||
                    ((phase == LOST || phase == SEARCH || phase == BACK) && resume == APPROACH);
      float approach = f.pos() - entry;
      freeReturn = !branch || step != (pickCommand ? PICK : DROP) || approach < 8 || approach > 28;
      // Di luar cabang terpetakan, cari simpang pertama dalam batas ruas objek arena.
      travel = freeReturn ? 16.5f : approach;
      cancelRecovery();
      enter(ALIGN, f, pickCommand ? "ALIGN_PICK" : "ALIGN_DROP");
      return {0,0};
    }
    if ((phase == LOST || phase == SEARCH || phase == BACK) && f.ms - lostTime >= RECOVERY_MAX_MS)
      return retry(f, "CARI batas ZERO");
    if (retreatActive) {
      // Stiker yang baru terbaca saat mundur dan menutupi IR harus dilintasi.
      if (!cfg.lineOnly && f.ir.kind == ZERO &&
          ((f.color == COL_YELLOW && !yellowLocked) || (f.color == COL_BLUE && !blueLocked))) {
        cancelRecovery();
        return marker(f);
      }
      if (f.color == COL_YELLOW || f.color == COL_BLUE)
        blockMarker = true;
      if (f.color == COL_YELLOW && freshSample == COL_YELLOW &&
          ((step == CP1 && cp == 0) || (step == CP2 && cp == 1 && placed)))
        pendingCP = true;
      observeRetreat(f, freshSample);
      // Pemulihan biasa tidak mengonsumsi simpang secara mundur.
      return recover(f);
    }
    // Kandidat CP mundur harus terlihat lagi saat maju, pada ruas yang sama.
    if (pendingCP) {
      float forward = f.pos() - cpRestart;
      if (phase != FOLLOW || f.ir.kind != TRACK ||
          (f.color != COL_NONE && f.color != COL_YELLOW) ||
          f.ms - cpRestartMs > 500 || forward > 5.f) {
        pendingCP = false;
      } else {
        if (freshSample != COL_COUNT)
          cpSamples = freshSample == COL_YELLOW ? cpSamples + 1 : 0;
        if (cpSamples >= 2 && forward >= .8f && expectedMarker(f)) {
          pendingCP = blockMarker = false;
        }
      }
    }
    if (blockMarker && phase == FOLLOW && f.ir.kind == TRACK &&
        neutral(f.color) && freshSample == f.color)
      blockMarker = false;
    bool passColor = f.color == COL_YELLOW || f.color == COL_BLUE;
    if (!cfg.lineOnly && !blockMarker && passColor &&
        zone != f.color &&
        (f.color == COL_YELLOW ? !yellowLocked : !blueLocked)) {
      cancelRecovery();
      return marker(f);
    }
    if (phase == REACQUIRE) return reacquire(f);
    // Stiker yang tidak berhak memicu servo tetap bisa menutupi garis.
    // Satu jatah per lintasan, tanpa mengambil alih pivot atau mundur.
    if (pad && !validPad && f.ir.kind == ZERO && zone == COL_NONE && !startProbe &&
        (phase == FOLLOW || phase == APPROACH ||
         (phase == LOST && !wasPivot && (resume == FOLLOW || resume == APPROACH)))) {
      if (!padPassUsed) {
        padPassUsed = true;
        padPassMs = f.ms;
        padPassL = f.l;
        padPassR = f.r;
      }
      if (f.ms-padPassMs < 450 && fmaxf(f.l-padPassL, f.r-padPassR) < 4.5f) {
        if (phase == LOST) enter(resume, f, "PAD_PASS");
        hits = 0;
        decision = PAD_PASS;
        label = "PAD_PASS";
        return {58,58};
      }
    }
    if (!cfg.lineOnly && phase == FOLLOW && passColor && zone == COL_NONE && f.ir.kind == ZERO) {
      // Penanda yang tersentuh lagi tetap dilintasi tanpa skor ulang.
      return loseLine(f);
    }
    if (!cfg.lineOnly && zone != COL_NONE && phase != TURN && phase != ADVANCE)
      return marker(f);
    // Selama pengereman roda belum mundur. Penanda terlambat masih sah.
    if (phase == BACK && !reversing && f.color == COL_BLACK && f.ir.kind == ZERO && !triedBlack) {
      triedBlack = true;
      phase = resume;
      return loseLine(f);
    }
    if (phase == BACK && !reversing && passColor)
      enter(LOST, f, "TCS terlambat");
    // [RUTE-15] Tahan simpang selama warna awal belum terkonfirmasi.
    if (startProbe) {
      if (f.color != COL_NONE) {
        startProbe = false; // Proses warna terkonfirmasi pada siklus yang sama.
      } else {
        bool gap = history && f.ir.kind == ZERO;
        if (!gap && !readyAtStart(f.ir)) return retry(f, "CARI START - garis bergeser");
        if (f.ms - routeTime >= 350 || f.l >= 2 || f.r >= 2)
          return retry(f, "CARI START - warna tetap transisi");
        if (gap) return straight(f, 64);
        Pwm p = track(f, clip(cfg.base * cfg.early, 0, 105));
        label = "START cek transisi";
        return {int(clip(p.l, 0, 80)), int(clip(p.r, 0, 80))};
      }
    }
    if (phase == TURN || phase == ADVANCE) {
      if (zone != COL_NONE) {
        if (f.ms - zoneTime > 4000 || f.pos() - zone0 > 26)
          zone = COL_NONE;
        else if (neutral(f.color) && f.pos() - zone0 >= 2) {
          lastYellowStep = step;
          zone = COL_NONE;
        }
      }
      return junction(f);
    }
    // Odometri hanya mengubah laju. Jangan menggeser indeks, mereset timer
    // atau memotong GAP/SEARCH. Simpang dan penanda tetap lewat validasi biasa.
    if (!cfg.lineOnly && !seekingRed() && zone == COL_NONE &&
        (phase == FOLLOW || (phase == LOST && resume == FOLLOW)) &&
        progress(f) > maxSegment()) {
      if (!history && !expectedMarker(f)) return retry(f, "CARI ruas tanpa riwayat");
      segmentLate = true;
    }
    if (seekingRed() && (progress(f) >= 20.5f || f.ms - routeTime >= 4500))
      return retry(f, "CARI jalur merah");
    if (!cfg.lineOnly && (f.ms - routeTime > 45000 || progress(f) > 350))
      segmentLate = true;
    bool branch = phase == APPROACH ||
                  ((phase == LOST || phase == SEARCH || phase == BACK) && resume == APPROACH);
    if (branch && (f.pos() - entry > 30 || f.ms - routeTime > 8000))
      return retry(f, "CARI batas objek");
    if (phase == LOST || phase == BACK || phase == SEARCH)
      return recover(f);
    return follow(f);
  }
};
} // namespace edu

