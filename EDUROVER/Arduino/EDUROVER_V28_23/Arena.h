#pragma once
// EDUROVER V28.23 | Kalibrasi di NVS rover26.
// Cari [MISI-01] di junction.h untuk urutan keputusan setiap siklus.

// ---------------------------------------------------------------------
// LIBRARY (dimuat sebelum makro Serial dipasang)
// ---------------------------------------------------------------------
#include <Arduino.h>
#include <esp_sleep.h>
#include <Wire.h>
#include <Adafruit_MCP23X17.h>

#include <Adafruit_TCS34725.h>

#include <WiFi.h>
#include <atomic>
#include "ping/ping_sock.h"
#include "wifi_health.h"

struct RunSample;
#include <WebServer.h>
#include <Update.h>
#include <ESPmDNS.h>
#include <ArduinoOTA.h>
#include <Preferences.h>
#include <HTTPClient.h>
#include <NetworkClientSecure.h>
#include <cJSON.h>
#include "edu_diagnostics.h"
#include <time.h>

// ---------------------------------------------------------------------
// KONFIGURASI DAN DRIVER RENDAH
// ---------------------------------------------------------------------
#include "config.h"


#include <freertos/FreeRTOS.h>
#include <freertos/task.h>
#include <freertos/queue.h>
#if EDU_CORE3
#include "driver/i2s_std.h"
#if defined(I2S_STD_CLK_DEFAULT_CONFIG)
#define EDU_I2S_CLK(rate) I2S_STD_CLK_DEFAULT_CONFIG(rate)
#else
#define EDU_I2S_CLK(rate) I2S_STD_CLK_CONFIG_DEFAULT(rate)
#endif
#if defined(I2S_STD_PHILIPS_SLOT_DEFAULT_CONFIG)
#define EDU_I2S_SLOT(bits, mode) I2S_STD_PHILIPS_SLOT_DEFAULT_CONFIG(bits, mode)
#else
#define EDU_I2S_SLOT(bits, mode) I2S_STD_PHILIPS_SLOT_CONFIG(bits, mode)
#endif
#else

#endif

// netlog.h memasang `#define Serial NetSerial`; harus setelah semua
// header library di atas.
#include "netlog.h"

#include "shared_state.h"

#include "rover_hw.h"

#include "audio_battery.h"

#include "color.h"


#include "line_follow.h"

#include "junction.h"

#include "mission.h"

#include "net_web.h"

#include "web_pages.h"


// =====================================================================
// SERVER HTTP
// =====================================================================
WebServer g_web(80);
static edu::WifiHealth wifiHealth;
static std::atomic<uint32_t> wifiEpoch{0};

// =====================================================================
// STATE GLOBAL
// =====================================================================
// --- Jaringan dan kontrol manual (ditulis task core 0) ---
volatile bool g_otaBusy = false;
volatile bool g_powerOff = false;
volatile bool g_cancelDrive = false, g_calBusy = false;
volatile uint8_t g_startId = 0;
uint32_t servoTick = 0;
uint8_t servoCycle = 0;
volatile uint8_t g_manKeys = 0;
volatile int g_manSpd = MAN_SPD_DEFAULT;
volatile uint8_t g_manTurn = 65;
volatile uint32_t g_manStamp = 0;

// --- Misi ---
volatile uint8_t g_msState = MST_IDLE;
volatile uint8_t g_msReq = REQ_NONE;
volatile int g_calId = 0;
char g_calMsg[140] = "-";
volatile bool g_estop = false;
volatile int g_apiL = 0, g_apiR = 0;
volatile uint32_t g_apiStamp = 0, g_apiTtl = 0;
volatile uint32_t g_missionT0 = 0, g_missionT1 = 0;
volatile int g_score = 0;
volatile bool g_carrying = false;

uint8_t g_seg = 0, g_planIdx = 0, g_cpCount = 0;
edu::Nav nav;
bool hardwareOK = false;
bool g_lineNow[7] = {};
const char *g_lineState = "IDLE";
float g_dbgErr = 0, g_dbgCorr = 0;
int g_dbgLeft = 0, g_dbgRight = 0;
volatile int g_baseSpeed = 160;
volatile float g_advCm = ADV_CM, g_slowScale = 1;
volatile uint8_t g_speedProfile = SPEED_PROFILE, g_runMode = TEST_MODE;
uint32_t tickMs = 0, startMs = 0, uncertainMs = 0, moveMs[2] = {};
long lastPulse[2] = {};
// [SET-02] Pilih PWM dasar dari profil dashboard.
void applySpeedProfile(uint8_t i) {
  if (i >= SPEED_PROFILE_COUNT)
    return;
  g_speedProfile = i;
  g_baseSpeed = SPEED_PROFILES[i].base;
}
// --- Encoder (ditulis ISR) ---
volatile long g_cnt[2] = {0, 0};

// --- Tabel perangkat keras ---
// Catatan: in1/in2 adalah nomor BIT pada MCP23017 GPIOA, bukan GPIO ESP32.
const MotorCfg MOT[2] = {{EDU_A_PWM, EDU_A_IN1_BIT, EDU_A_IN2_BIT, EDU_A_ENC_A, EDU_A_ENC_B},
                         {EDU_B_PWM, EDU_B_IN1_BIT, EDU_B_IN2_BIT, EDU_B_ENC_A, EDU_B_ENC_B}};
const bool MOT_INV[2] = {EDU_INV_A, EDU_INV_B};

// --- Objek perangkat keras ---
EduRoverV4 edurover;
EduAudio audio;
EduBattery battery;

// --- Tabel nada (pasangan frekuensi Hz dan durasi ms) ---
const uint16_t SEQ_START[] = {660, 120, 880, 120, 1320, 240};
const uint16_t SEQ_PICK[] = {900, 120, 1100, 120};
const uint16_t SEQ_PLACE[] = {1200, 100, 1600, 180};
const uint16_t SEQ_FINISH[] = {523, 130, 659, 130, 784, 130, 1047, 130, 1568, 350};
const uint16_t SEQ_CP[] = {1000, 120};
const uint16_t SEQ_CP2[] = {1000, 120, 0, 100, 1300, 120};
const uint16_t SEQ_BONUS[] = {1200, 100, 1800, 160};
const uint16_t SEQ_PENALTY[] = {440, 150, 220, 350};
const uint16_t SEQ_LOWBATT[] = {440, 150, 0, 100, 440, 150};
const uint16_t SEQ_ERROR[] = {300, 250, 0, 100, 300, 250};
const uint16_t SEQ_POWER_ON[] = {523, 90, 659, 90, 784, 90, 1047, 220};
const uint16_t SEQ_POWER_OFF[] = {1047, 110, 784, 110, 659, 110, 440, 320};

// Jumlah entri tiap tabel nada, dipakai _playId() di audio_battery.h.
const uint8_t SEQ_LEN_START = SEQ_LEN(SEQ_START);
const uint8_t SEQ_LEN_PICK = SEQ_LEN(SEQ_PICK);
const uint8_t SEQ_LEN_PLACE = SEQ_LEN(SEQ_PLACE);
const uint8_t SEQ_LEN_FINISH = SEQ_LEN(SEQ_FINISH);
const uint8_t SEQ_LEN_CP = SEQ_LEN(SEQ_CP);
const uint8_t SEQ_LEN_CP2 = SEQ_LEN(SEQ_CP2);
const uint8_t SEQ_LEN_BONUS = SEQ_LEN(SEQ_BONUS);
const uint8_t SEQ_LEN_PENALTY = SEQ_LEN(SEQ_PENALTY);
const uint8_t SEQ_LEN_LOWBATT = SEQ_LEN(SEQ_LOWBATT);
const uint8_t SEQ_LEN_ERROR = SEQ_LEN(SEQ_ERROR);
const uint8_t SEQ_LEN_POWER_ON = SEQ_LEN(SEQ_POWER_ON);
const uint8_t SEQ_LEN_POWER_OFF = SEQ_LEN(SEQ_POWER_OFF);

/** Pintasan antre nada. */
// [AUDIO-01] Masukkan nada ke antrean agar pembacaan IR tetap berjalan.
void playSound(uint8_t id) {
  audio.play(id);
}

// =====================================================================
// ODOMETRI
// =====================================================================
// [ENC-01] Hitung jarak rata-rata kedua roda dalam cm.
float odo() {
  return edurover.distanceCm();
}

// =====================================================================
// EVENT MISI
// =====================================================================
static EduEvent g_evBuf[EDU_EV_MAX];
// The check sequence identifies one encounter even while reports are buffered.
static uint32_t activeRed = 0;
volatile uint32_t g_evTotal = 0;
// Izin gerak terikat sesi Wi-Fi. Hanya worker TLS yang boleh memberi izin.
struct OnlineCfg { char ssid[33], pass[65], url[161], key[161]; };
static OnlineCfg oc={EDU_WIFI_SSID,EDU_WIFI_PASS,EDU_REPORT_URL,EDU_REPORT_API_KEY};
static std::atomic<int> lastHttp{0},netStage{0},lastPost{0};
static std::atomic<uint32_t> permitEpoch{0},ackTime{0},g_evSent{0};
static std::atomic<bool> netSaving{false},workerOK{false},apiOK{false},runOK{false},checkNow{true};
static bool linkedNow(){return WiFi.status()==WL_CONNECTED && uint32_t(WiFi.localIP())!=0;}
static bool permitMotion(){
 return apiOK.load()&&!netSaving&&permitEpoch.load()==wifiEpoch.load()&&millis()-ackTime.load()<12000;
}
static bool arenaAllowed(){return permitMotion()&&runOK.load();}
static void revokeLink(){apiOK=false;runOK=false;}
static void loadOnline(){
 Preferences p;
 if(!p.begin("edu_link",true))return;
 OnlineCfg tmp{};
 if(p.getBytesLength("v1")==sizeof(tmp)&&p.getBytes("v1",&tmp,sizeof(tmp))==sizeof(tmp)
 &&tmp.ssid[0]&&tmp.key[0]&&!tmp.ssid[32]&&!tmp.pass[64]&&!tmp.url[160]&&!tmp.key[160]&&!strncmp(tmp.url,"https://",8))oc=tmp;
 p.end();
}
static bool goodURL(const String &u){
 if(!u.startsWith("https://")||u.length()>160)return false;
 int end=u.indexOf('/',8);String h=u.substring(8,end<0?u.length():end);
 if(!h.length()||h.indexOf('.')<1||h.endsWith(".")||h.endsWith(".local"))return false;
 for(size_t i=8;i<u.length();++i){
  char c=u[i];if(!isalnum((unsigned char)c)&&c!='.'&&c!='-'&&c!='/'&&c!='_'&&c!='~')return false;
 }
 return true;
}

static portMUX_TYPE g_evMux = portMUX_INITIALIZER_UNLOCKED;

// [LOG-01] Simpan waktu, skor dan posisi saat peristiwa terjadi.
void logEvent(uint8_t type, int pts, uint8_t cp, float odoCm) {
  uint32_t id;
  // Waktu event dihitung relatif terhadap awal misi.
  uint32_t t = g_missionT0 ? (uint32_t)(millis() - g_missionT0) : 0;
  int sc;
  portENTER_CRITICAL(&g_evMux);
  g_score = g_score + pts;
  sc = g_score;
  id = g_evTotal + 1;
  EduEvent &e = g_evBuf[(id - 1) % EDU_EV_MAX];
  if (type == EVT_RED_CHECK) activeRed = id;
  e.encounter = activeRed;
  if (type == EVT_RED_AVOIDED || type == EVT_RED_VIOLATION || type == EVT_RED_REVIEW || type == EVT_START)
    activeRed = 0;
  e.id = id;
  e.tMs = t;
  e.type = type; e.arenaRun = (g_runMode == 0);
  e.cp = cp;
  e.pts = (int8_t)pts;
  e.score = (int16_t)sc;
  e.odoCm = odoCm;
  g_evTotal = id;
  portEXIT_CRITICAL(&g_evMux);
  LOGI("[evt #%lu] %s  t=%.2f s  cp=%u  odo=%.1f cm  poin=%+d  skor=%d\n", (unsigned long)id,
       EVT_NAME[type], t / 1000.0f, (unsigned)cp, odoCm, pts, sc);
}

// [LOG-02] Ambil peristiwa yang masih tersedia di buffer.
bool evGet(uint32_t id, EduEvent &out) {
  bool ok = false;
  portENTER_CRITICAL(&g_evMux);
  if (id >= 1 && id <= g_evTotal && (g_evTotal - id) < (uint32_t)EDU_EV_MAX) {
    out = g_evBuf[(id - 1) % EDU_EV_MAX];
    ok = true;
  }
  portEXIT_CRITICAL(&g_evMux);
  return ok;
}

// [LOG-03] Ubah satu peristiwa menjadi JSON untuk server lomba.
String evJson(const EduEvent &e) {
  String s;
  s.reserve(EDU_EV_JSON_RESERVE);
  s += "{\"id\":";
  s += e.id;
  s += ",\"robot\":\"";
  s += EDU_ROBOT_ID;
  s += "\"";
  s += ",\"type\":\"";
  s += EVT_NAME[e.type];
  s += "\"";
  s += ",\"t_ms\":";
  s += e.tMs;
  s += ",\"checkpoint\":";
  s += (int)e.cp;
  s += ",\"odo_cm\":";
  s += String(e.odoCm, 1);
  s += ",\"points\":";
  s += (int)e.pts;
  s += ",\"score\":";
  s += (int)e.score;
  s += "}";
  return s;
}

// =====================================================================
// INTERUPSI ENCODER
// Kedua kanal memakai ISR yang sama sehingga setiap tepi menambah satu
// pulsa. Hitungan 2x ini sudah diperhitungkan pada COUNTS_PER_CM.
// =====================================================================
// [ENC-02] Tambah penghitung saat sinyal encoder motor A berubah.
void IRAM_ATTR isrEnc0() {
  g_cnt[0] = g_cnt[0] + 1;
}
// [ENC-03] Tambah penghitung saat sinyal encoder motor B berubah.
void IRAM_ATTR isrEnc1() {
  g_cnt[1] = g_cnt[1] + 1;
}

// [IR-07] Normalisasi per kanal. Satu bit aktif jika sama dengan level hitam.
bool readLine(bool s[7]) {
  uint8_t bits;
  if (!edurover.rawBits(bits))
    return false;
  bits = irOK ? (bits ^ cal.ir[0]) : (EDU_LINE_ACTIVE ? bits : bits ^ 127);
  for (int i = 0; i < 7; i++)
    s[i] = bits & (64 >> i);
  return true;
}
// =====================================================================
// REKAMAN RUN (FLIGHT RECORDER)
// Buffer statis di RAM (tanpa alokasi heap) untuk mengekspor seluruh
// jejak 1 run (IR, error, PWM, odometri, warna, checkpoint, flag) ke CSV.
// =====================================================================
struct RunSample {
  uint32_t tMs;
  float odoCm;
  long pulseL, pulseR;
  uint8_t bits;
  int8_t err10;
  int16_t pwmL;
  int16_t pwmR;
  uint8_t seg;
  uint8_t planIdx;
  uint8_t cp;
  uint8_t colCur;
  uint8_t colNear;
  uint8_t check, streak, votes;
  uint8_t holding:1, decisionColor:4, startId:3;
  uint8_t batteryDv; // tegangan terfilter, resolusi 0,1 V pada byte padding lama
  float d2, limit, spread; // -1 jika pengukuran jarak tidak tersedia
  uint32_t sampleMs;
  const char *phase;
  uint16_t colC, rawR, rawG, rawB;
  uint8_t flags; // bit0=lost, bit1=back, bit2=search, bit3=zona, bit4=penanda
  uint8_t departed, relock;
  edu::Decision decision;
};
static_assert(sizeof(RunSample) == 64, "RunSample harus tetap 64 byte");
// CSV di PSRAM agar RAM internal tersedia untuk koneksi TLS.
static RunSample *g_runLog = nullptr;
static volatile uint16_t g_runLogN = 0;
static portMUX_TYPE csvMux = portMUX_INITIALIZER_UNLOCKED;
static uint32_t csvRun = 0, bootId = 0, runNumber = 0;
static bool runLogOpen = false, lastCheck = false;
static constexpr uint16_t CSV_PAGE = 16;

// Tidak ada alokasi, format atau pengiriman HTTP di dalam critical section.
static bool csvCopy(uint32_t run, uint16_t index, RunSample &out, uint32_t &sequence) {
  portENTER_CRITICAL(&csvMux);
  bool ok = run == csvRun && index < g_runLogN;
  if (ok) { out = g_runLog[index]; sequence = runNumber; }
  portEXIT_CRITICAL(&csvMux);
  return ok;
}
static void csvInfo(uint32_t &run, uint16_t &rows) {
  portENTER_CRITICAL(&csvMux);
  run = csvRun;
  rows = g_runLogN;
  portEXIT_CRITICAL(&csvMux);
}
static bool csvNumber(const String &arg, uint32_t &value) {
  if (!arg.length() || arg.length()>10) return false;
  value=0;
  for (unsigned i=0;i<arg.length();++i) {
    unsigned digit=arg[i]-'0';
    if (digit>9 || value>(2147483647u-digit)/10u) return false;
    value=value*10u+digit;
  }
  return true;
}
static unsigned long g_runLogLastMs = 0;
static uint8_t figSamples = 0;

// [LOG-04] Kosongkan rekaman saat memulai percobaan baru.
void runLogReset() {
  portENTER_CRITICAL(&csvMux);
  csvRun = csvRun >= 2147483647u ? 1 : csvRun+1;
  g_runLogN = 0;
  ++runNumber;
  portEXIT_CRITICAL(&csvMux);
  g_runLogLastMs = 0;
  figSamples = 0;
  runLogOpen = true;
  lastCheck = false;
}

// [LOG-05] Rekam sensor, langkah rute, fase dan PWM untuk CSV.
// Satu penulis di loop kontrol. Baris yang telah dipublikasikan tidak
// pernah ditimpa, termasuk ketika klien sedang mengunduh per halaman.
static bool keepRunRow(uint16_t rows, uint32_t elapsed, bool force,
                       bool transition, bool milestone, bool terminal) {
  if (rows >= RUN_LOG_MAX) return false;
  if (terminal) return true;
  if (rows >= RUN_LOG_MAX-1) return false;
  if (milestone) return true;
  if (rows >= RUN_LOG_MAX-32) return false;
  if (transition) return true;
  if (rows >= RUN_LOG_MAX-200) return false;
  return force || elapsed >= (rows >= RUN_LOG_MAX-500 ? 160u : RUN_LOG_PERIOD_MS);
}
void runLogRecord(bool force, bool transition, bool milestone,
                  ColorId usedColor, const char *stopReason) {
  if (!runLogOpen || !g_runLog) return;
  uint32_t now = millis();
  bool terminal = stopReason || nav.phase == edu::HALT || nav.phase == edu::DONE;
  if (!keepRunRow(g_runLogN, now-g_runLogLastMs, force, transition, milestone, terminal)) return;
  if (terminal) runLogOpen = false;
  g_runLogLastMs = now;
  RunSample &r = g_runLog[g_runLogN];
  r.phase = stopReason ? stopReason : g_lineState;
  r.tMs = g_missionT0 ? ((stopReason && g_missionT1 ? g_missionT1 : now) - g_missionT0) : 0;
  r.decisionColor = usedColor;
  r.startId = nav.startId;
  r.batteryDv = uint8_t(constrain(int(battery.volts()*10.f+.5f),0,255));
  r.odoCm = odo();
  r.pulseL = edurover.leftCount();
  r.pulseR = edurover.rightCount();
  uint8_t b = 0;
  for (int i = 0; i < 7; i++)
    if (g_lineNow[i])
      b |= (uint8_t)(1u << i);
  r.bits = b;
  r.err10 = (int8_t)constrain((int)(g_dbgErr * 10.0f), -120, 120);
  r.pwmL = terminal ? 0 : (int16_t)g_dbgLeft;
  r.pwmR = terminal ? 0 : (int16_t)g_dbgRight;
  r.seg = g_seg;
  r.planIdx = g_planIdx;
  r.cp = g_cpCount;
  r.colCur = (uint8_t)g_colCur;
  r.colNear = g_cd.valid ? g_cd.nearest : COL_COUNT;
  r.check = colorCheck(now);
  r.votes = neutralVotes;
  r.holding = g_cd.holding;
  r.streak = candidateColor == COL_NONE ? 0 : consecutive;
  r.d2 = g_cd.valid ? g_cd.d[g_cd.nearest] : -1;
  r.limit = g_cd.valid ? g_cd.lim : -1;
  r.spread = g_cd.valid ? g_cd.spread : -1;
  r.sampleMs = lastColorMs ? lastColorMs - startMs : 0;
  r.rawR = edurover.colorLast('R');
  r.rawG = edurover.colorLast('G');
  r.rawB = edurover.colorLast('B');
  r.colC = edurover.colorLast('C');
  uint8_t fl = 0;

  if (nav.phase == edu::LOST)
    fl |= 1;
  if (nav.phase == edu::BACK)
    fl |= 2;
  if (nav.phase == edu::SEARCH || nav.phase == edu::REACQUIRE)
    fl |= 4;
  if (nav.zone != COL_NONE)
    fl |= 8;
  if (g_colCur >= COL_PURPLE && g_colCur <= COL_GREEN)
    fl |= 16;
  r.flags = fl;
  r.departed = nav.departed;
  r.relock = uint8_t(nav.relock);
  r.decision = stopReason ? edu::NAV_NORMAL : nav.decision;
  portENTER_CRITICAL(&csvMux);
  g_runLogN = g_runLogN + 1;
  portEXIT_CRITICAL(&csvMux);
}

// [MAN-01] Terjemahkan kombinasi tombol menjadi kecepatan kiri dan kanan.
void manualStep() {
  if(!permitMotion()){edurover.stopMotors();g_manKeys=0;return;}
  stableColor();
  readLine(g_lineNow);
  // Perintah manual kedaluwarsa bila tidak ada pembaruan dari browser,
  // sehingga robot berhenti sendiri saat koneksi putus.
  uint32_t stamp = g_manStamp;
  if (millis() - stamp > MANUAL_TIMEOUT_MS) {
    if (stamp == g_manStamp) g_manKeys = 0;
    edurover.drive(0, 0);
    return;
  }
  uint8_t k = g_manKeys;
  int sp = g_manSpd;
  int fwd = ((k & 1) ? 1 : 0) - ((k & 2) ? 1 : 0);
  int turn = ((k & 8) ? 1 : 0) - ((k & 4) ? 1 : 0);
  int l, r;
  if (fwd != 0) {
    // Maju/mundur dengan belok: roda dalam diperlambat MAN_INNER.
    int outer = fwd * sp;
    int inner = outer * (100 - g_manTurn) / 100;
    l = (turn > 0) ? outer : (turn < 0 ? inner : outer);
    r = (turn > 0) ? inner : (turn < 0 ? outer : outer);
  } else {
    // Tanpa maju/mundur: berputar di tempat.
    l = turn * (int)(sp * MAN_PIVOT);
    r = -l;
  }
  if (!permitMotion() || g_cancelDrive || g_estop || g_otaBusy || g_runMode != 9) {
    edurover.stopMotors();
    return;
  }
  if (k == 16 || k == 32) {
    l = k == 16 ? 85 : 0;
    r = k == 32 ? 85 : 0;
  }
  edurover.drive(l, r);
  if (l || r) edurover.update();
}

// Tes dipilih saat runtime. Servo hanya bergerak sesudah START.
void testLoop() {
  stableColor();
  readLine(g_lineNow);
  uint32_t now = millis();
  if (g_runMode == 3) {
    if (now - servoTick >= 1200) {
      bool closed = servoCycle % 2;
      if (!edurover.gripPWMOk(closed)) {
        g_lineState = "STOP PWM gripper";
        missionStop();
        return;
      }
      if (++servoCycle >= 7) {
        g_lineState = "3 siklus servo selesai";
        g_missionT1 = now;
        g_msState = MST_FINISHED;
        g_estop = true;
        return;
      }
      servoTick = now;
      if (closed) edurover.servoPair(SERVO_OPEN1, SERVO_OPEN2);
      else edurover.servoPair(SERVO_CLOSED1, SERVO_CLOSED2);
      g_lineState = closed ? "Servo buka" : "Servo tutup";
    }
  } else if (now - servoTick >= 200) {
    servoTick = now;
    if (g_runMode == 1)
      LOGI("[TCS] %s %s\n", COLOR_NAME[g_colCur], checkName[colorCheck(now)]);
    else
      LOGI("[IR] %d%d%d%d%d%d%d enc=%ld/%ld\n",g_lineNow[0],g_lineNow[1],g_lineNow[2],
           g_lineNow[3],g_lineNow[4],g_lineNow[5],g_lineNow[6],edurover.leftCount(),edurover.rightCount());
  }
  delay(2);
}
void cancelDrive() {
  g_apiTtl = 0;
  g_manKeys = 0;
  g_manStamp = 0;
  g_cancelDrive = true;
}
bool lockedConfig() {
  return netSaving || g_msState == MST_RUNNING || g_msState == MST_STARTING || g_otaBusy ||
         g_calBusy || g_msReq != REQ_NONE;
}
bool manualReady() {
  return permitMotion() && g_runMode == 9 && g_msState == MST_IDLE && !g_estop && !lockedConfig() && hardwareOK;
}
// [MISI-07] Bersihkan riwayat gerak dan skor tanpa menghapus kalibrasi.
void missionResetState() {
  nav.resetMission();
  g_cpCount = g_seg = g_planIdx = 0;
  g_carrying = false;
  g_score = 0;
  g_missionT0 = g_missionT1 = 0;
  g_apiTtl = 0;
  g_manKeys = 0;
  g_manStamp = 0;
  g_dbgLeft = g_dbgRight = 0;
  g_dbgErr = g_dbgCorr = 0;
  g_lineState = "IDLE";
  colorReset();
  edurover.stopMotors();
}
// [MISI-08] Salin setelan aktif, buka gripper dan mulai jeda START.
void missionStart() {
  if(!permitMotion() || (g_runMode==0 && (!arenaAllowed() || g_evSent.load()!=g_evTotal))){
    checkNow=true;edurover.stopMotors();g_lineState="Cek koneksi dan izin arena";return;
  }
  if (g_msState != MST_IDLE || g_estop || g_runMode==9 || g_otaBusy || g_calBusy)
    return;
  if (!hardwareOK || !irOK || !colorOK || g_otaBusy) {
    strcpy(g_calMsg, "Periksa perangkat dan 11 kalibrasi, lalu RESET");
    missionStop();
    return;
  }
  missionResetState();
  if (g_runMode >= 1 && g_runMode <= 3) {
    servoCycle = 0;
    servoTick = g_missionT0 = millis();
    g_lineState = g_runMode==1 ? "Tes warna" : g_runMode==2 ? "Tes IR dan encoder" : "Servo buka";
    if (g_runMode==3) edurover.servoPair(SERVO_OPEN1,SERVO_OPEN2);
    g_msState = MST_RUNNING;
    return;
  }
  runLogReset(); // RESET dashboard mempertahankan CSV sampai START berikutnya.
  edurover.resetDistance();
  g_lineState = "Periksa warna dan IR";
  g_msState = MST_STARTING;
  startMs = millis();
  nav.cfg.base = g_baseSpeed;
  nav.cfg.axle = g_advCm;
  nav.cfg.early = g_slowScale;
  nav.cfg.trimL = TRIM_L;
  nav.cfg.trimR = TRIM_R;
  nav.cfg.wide = WIDE_CENTER;
  nav.cfg.backSafe = BACK_SAFE;
  nav.cfg.lineOnly = g_runMode == 8;
  nav.setStart(g_startId);
  g_planIdx = nav.step;
  g_cpCount = g_seg = nav.cp;
  nav.cfg.target = D_TARGET_CM;
  nav.cfg.jaw = D_JEPIT_CM;
  nav.cfg.servoMs = SERVO_WAIT_MS;
  edurover.servoPair(SERVO_OPEN1, SERVO_OPEN2);
  playSound(SND_START);
}
// [MISI-09] Kunci motor dan catat waktu operator menghentikan misi.
void missionStop() {
  g_estop = true;
  cancelDrive();
  g_msReq = REQ_NONE;
  if (g_msState == MST_FINISHED)
    return;
  g_apiStamp = 0;
  if (g_msState == MST_RUNNING) {
    g_missionT1 = millis();
    g_msState = MST_STOPPED;
    if (activeRed) logEvent(EVT_RED_REVIEW, 0, g_cpCount, odo());
    logEvent(EVT_STOP, 0, g_cpCount, odo());
  } else {
    g_msState = MST_STOPPED;
  }
}

// STOP juga dapat berasal dari task jaringan. Hanya loop kontrol yang
// menutup CSV, sesudah motor dimatikan dan sebelum status RESET dibersihkan.
void closeStoppedRun() {
  if (runLogOpen && g_msState == MST_STOPPED) {
    edurover.stopMotors();
    runLogRecord(true, true, true, g_colCur, g_otaBusy ? "STOP OTA" : "STOP operator");
  }
}
// [MISI-10] Proses permintaan dashboard pada loop utama.
void missionService() {
  uint8_t rq = g_msReq;
  if (!rq)
    return;
  g_calBusy = rq == REQ_COLOR_CAL || rq == REQ_COLOR_RESET;
  // Tahan permintaan hingga pemrosesan selesai agar konfigurasi tidak berubah saat START.
  switch (rq) {
  case REQ_START:
    missionStart();
    break;
  case REQ_RESET:
    if (g_msState != MST_RUNNING && g_msState != MST_STARTING) {
      if (!hardwareOK || !colorOK || !irOK)
        break;
      closeStoppedRun();
      g_estop = false;
      missionResetState();
      g_msState = MST_IDLE;
    }
    break;
  case REQ_COLOR_CAL:
    if (g_msState != MST_RUNNING && g_msState != MST_STARTING) {
      missionStop();
      edurover.stopMotors();
      colorCalibrate(g_calId);
    }
    break;
  case REQ_COLOR_RESET:
    if (g_msState != MST_RUNNING && g_msState != MST_STARTING) {
      missionStop();
      edurover.stopMotors();
      colorResetCal();
    }
    break;
  case REQ_GRIP_OPEN:
    if (permitMotion() && g_msState == MST_IDLE)
      edurover.servoPair(SERVO_OPEN1,SERVO_OPEN2);
    break;
  case REQ_GRIP_CLOSE:
    if (permitMotion() && g_msState == MST_IDLE)
      edurover.servoPair(SERVO_CLOSED1,SERVO_CLOSED2);
    break;
  default:
    break;
  }
  g_msReq = REQ_NONE;
  g_calBusy = false;
}

// [MISI-11] Perbarui sensor saat diam dan batasi masa berlaku drive manual.
void idleStep() {
  static bool driving = false;
  edurover.update();
  stableColor();
  readLine(g_lineNow);
  // Perintah drive dari REST API hanya berlaku selama TTL-nya.
  if (permitMotion() && !g_estop && (uint32_t)(millis() - g_apiStamp) < (uint32_t)g_apiTtl) {
    edurover.drive(g_apiL, g_apiR);
    driving = true;
  } else if (driving || g_manStamp) {
    g_manStamp = 0;
    g_apiTtl = 0;
    edurover.stopMotors();
    driving = false;
  }
  delay(2);
}

// =====================================================================
// PERINTAH SERIAL DAN TOMBOL BOOT
// =====================================================================
// [INPUT-01] Terjemahkan s, x dan r menjadi START, STOP dan RESET.
void inputCmd(char c) {
  if (c >= 'A' && c <= 'Z')
    c += 32;
  bool busy = (g_msState == MST_RUNNING || g_msState == MST_STARTING);
  if (c != 'x' && lockedConfig()) return;
  if (c == 's' && !busy)
    g_msReq = REQ_START;
  else if (c == 'r' && !busy)
    g_msReq = REQ_RESET;
  else if (c == 'x')
    missionStop();
}

// [INPUT-02] Baca serial dan bedakan tekan singkat dengan tahan BOOT.
void inputPoll() {
  while (Serial.available())
    inputCmd((char)Serial.read());
#if EDU_START_BTN_PIN >= 0
  static bool init = false, raw = false, st = false, handled = false;
  static uint32_t tRaw = 0, tDown = 0;
  if (!init) {
    pinMode(EDU_START_BTN_PIN, INPUT_PULLUP);
    init = true;
  }
  uint32_t now = millis();
  bool r = (digitalRead(EDU_START_BTN_PIN) == LOW);
  if (r != raw) {
    raw = r;
    tRaw = now;
  }
  if (now - tRaw >= EDU_BTN_DEBOUNCE_MS && st != raw) {
    st = raw;
    if (st) {
      tDown = now;
      handled = false;
      // Menekan tombol saat misi berjalan = STOP.
      if (g_msState == MST_RUNNING || g_msState == MST_STARTING || (g_runMode==9 && g_msState==MST_IDLE && g_manKeys)) {
        inputCmd('x');
        handled = true;
      }
    } else if (!handled && (now - tDown) < EDU_BTN_LONG_MS) {
      inputCmd('s'); // tekan singkat saat idle = START
    }
  }
  // Tahan lama saat idle = RESET.
  if (st && !handled && (now - tDown) >= EDU_BTN_LONG_MS) {
    inputCmd('r');
    handled = true;
  }
#endif
}

// =====================================================================
// REST API
// =====================================================================
static const char API_INDEX[] PROGMEM =
    "{\"name\":\"" EDU_FW_NAME " " EDU_FW_VERSION "\",\"version\":" EDU_FW_VERSION_NUM_S "}";

// [API-01] Siapkan header respons HTTP.
static void apiHeaders() {
  g_web.sendHeader("Access-Control-Allow-Origin", "*");
  g_web.sendHeader("Access-Control-Allow-Methods", "GET, POST, PUT, OPTIONS");
  g_web.sendHeader("Access-Control-Allow-Headers", "Content-Type, Authorization");
  g_web.sendHeader("Cache-Control", "no-store");
}

// [API-02] Kirim hasil JSON beserta status HTTP.
static void sendJson(int code, const String &body) {
  apiHeaders();
  g_web.send(code, "application/json", body);
}

// [API-03] Kembalikan alasan penolakan perintah.
static void sendErr(int code, const char *msg) {
  sendJson(code, String("{\"error\":\"") + msg + "\"}");
}

/**
 * Cek autentikasi untuk satu endpoint.
 *
 * @param write  true untuk endpoint yang mengubah state robot
 * @return       true bila permintaan boleh dilanjutkan
 * @note  Endpoint baca boleh tanpa autentikasi bila EDU_API_AUTH_READ = 0.
 */
// [API-04] Periksa autentikasi endpoint.
static bool apiAuth(bool write) {
  wifiHealth.traffic(millis());
  if (!write && !EDU_API_AUTH_READ)
    return true;
  if (g_web.authenticate(EDU_WEB_USER, EDU_OTA_PASS))
    return true;
  apiHeaders();
  g_web.requestAuthentication();
  return false;
}

// --- Helper penyusun JSON ---
// Koma pemisah hanya ditambahkan setelah ada isi, sehingga pemanggil bisa
// memulai String dengan "{" tanpa memikirkan elemen pertama.
// [API-05] Tambahkan nama kolom dan pemisah JSON.
static void jKey(String &s, const char *k) {
  if (s.length() > 1)
    s += ',';
  s += '"';
  s += k;
  s += "\":";
}
// [API-06] Tambahkan nilai teks ke JSON.
static void jStr(String &s, const char *k, const char *v) {
  jKey(s, k);
  s += '"';
  s += v;
  s += '"';
}
// [API-07] Tambahkan bilangan bulat ke JSON.
static void jInt(String &s, const char *k, long v) {
  jKey(s, k);
  s += v;
}
// [API-08] Atur jumlah desimal untuk nilai pengukuran.
static void jFloat(String &s, const char *k, float v, unsigned int dec) {
  jKey(s, k);
  s += String(v, dec);
}

/** Cari nilai kunci pada body JSON sederhana (tanpa library parser). */
// [API-09] Cari nilai pada isi permintaan JSON sederhana.
static bool jsonFind(const String &b, const char *key, String &out) {
  String k = String("\"") + key + "\"";
  int i = b.indexOf(k);
  if (i < 0)
    return false;
  i = b.indexOf(':', i + k.length());
  if (i < 0)
    return false;
  i++;
  int n = b.length();
  while (i < n && (b[i] == ' ' || b[i] == '\t' || b[i] == '\r' || b[i] == '\n'))
    i++;
  if (i >= n)
    return false;
  if (b[i] == '"') {
    int e = b.indexOf('"', i + 1);
    if (e < 0)
      return false;
    out = b.substring(i + 1, e);
    return true;
  }
  int j = i;
  while (j < n && b[j] != ',' && b[j] != '}' && b[j] != ' ' && b[j] != '\r' && b[j] != '\n')
    j++;
  out = b.substring(i, j);
  return out.length() > 0;
}

/** Ambil parameter dari query string atau body JSON. */
// [API-10] Ambil parameter dari URL atau isi permintaan.
static bool apiArg(const char *name, String &out) {
  if (g_web.hasArg(name)) {
    out = g_web.arg(name);
    return true;
  }
  if (g_web.hasArg("plain"))
    return jsonFind(g_web.arg("plain"), name, out);
  return false;
}

// [API-11] Gunakan nilai cadangan bila parameter angka tidak ada.
static int apiInt(const char *name, int def) {
  String v;
  return apiArg(name, v) ? (int)v.toInt() : def;
}

// [API-12] Susun data untuk panel pemantauan robot.
String statusJson() {
  uint8_t st = g_msState;
  uint32_t now = millis(), el = 0;
  // Waktu berhenti dihitung sampai g_missionT1, bukan sampai sekarang.
  if (g_missionT0)
    el = ((st == MST_RUNNING) ? now : (g_missionT1 ? g_missionT1 : now)) - g_missionT0;

  String s;
  s.reserve(EDU_STATUS_JSON_RESERVE);
  s += "{";
  jInt(s,"sta",linkedNow());
  jInt(s,"net_stage",netStage.load());
  jInt(s,"net_http",lastHttp.load());
  jInt(s,"net_post",lastPost.load());
  jInt(s,"api_ok",permitMotion());
  jInt(s,"arena_ok",arenaAllowed()&&g_evSent.load()==g_evTotal);
  jInt(s,"reports_pending",g_evTotal-g_evSent.load());
  jInt(s,"net_worker",workerOK.load());
  jInt(s,"csv_psram",g_runLog!=nullptr);
  jInt(s,"heap_max",ESP.getMaxAllocHeap());
  jStr(s, "robot", EDU_ROBOT_ID);
  jInt(s, "cpu_mhz", getCpuFrequencyMhz());
  jInt(s, "flash_bytes", ESP.getFlashChipSize());
  jInt(s, "psram_bytes", ESP.getPsramSize());
  jInt(s, "flash_hz", ESP.getFlashChipSpeed());
  jInt(s, "slot_bytes", ESP.getFreeSketchSpace());
  jStr(s, "basis_build", "AUTO2823-f7da87c4f2c7");
  uint32_t run;
  uint16_t rows;
  csvInfo(run, rows);
  jInt(s,"csv_run",run);
  jInt(s,"csv_rows",rows);
  jInt(s,"csv_page",CSV_PAGE);
  jInt(s,"mode",g_runMode);
  jInt(s,"start_id",g_startId);
  jInt(s,"cal_busy",g_calBusy);
  jInt(s,"corrections",nav.corrections);
  jInt(s,"bonus",nav.bonus);
  jInt(s,"pwm_l",st==MST_RUNNING ? g_dbgLeft : 0);
  jInt(s,"pwm_r",st==MST_RUNNING ? g_dbgRight : 0);
  jInt(s,"total_steps",edu::COUNT);
  jStr(s, "state", MST_NAME[st]);
  jInt(s, "elapsed_ms", el);
  jInt(s, "enc_l", edurover.leftCount());
  jInt(s, "enc_r", edurover.rightCount());
  jInt(s, "segment", g_seg);
  jInt(s, "checkpoints", g_cpCount);
  jInt(s, "plan_step", g_planIdx);
  jFloat(s, "odo_cm", odo(), 1);
  jInt(s, "score_estimate", g_score);

  jKey(s, "line");
  s += '"';
  for (int i = 0; i < 7; i++)
    s += g_lineNow[i] ? '1' : '0';
  s += '"';

  jStr(s, "phase", g_lineState);
  jStr(s, "route", g_planIdx < edu::COUNT ? edu::path[g_planIdx].name : "Gelombang menuju FINISH");
  jInt(s, "ready", hardwareOK && colorOK && irOK);
  jInt(s, "checks", hardwareOK | (colorOK << 1) | (irOK << 2) | (__builtin_popcount(cal.mask) << 3));
  jInt(s, "carrying", g_carrying);
  jStr(s, "color", COLOR_NAME[g_colCur]);

  jKey(s, "color_raw");
  s += "{\"r\":";
  s += (unsigned)edurover.colorLast('R');
  s += ",\"g\":";
  s += (unsigned)edurover.colorLast('G');
  s += ",\"b\":";
  s += (unsigned)edurover.colorLast('B');
  s += ",\"c\":";
  s += (unsigned)edurover.colorLast('C');
  s += "}";

  jKey(s, "color_dbg");
  s += "{\"valid\":";
  s += g_cd.valid ? "true" : "false";
  s += ",\"check\":\"";
  s += checkName[colorCheck(millis())];
  s += '"';
  s += ",\"votes\":";
  s += (unsigned)neutralVotes;
  s += ",\"holding\":";
  s += g_cd.holding ? "true" : "false";
  if (g_cd.valid) {
    s += ",\"nearest\":\"";
    s += COLOR_NAME[g_cd.nearest];
    s += '"';
    s += ",\"d\":";
    s += String(g_cd.d[g_cd.nearest], 6);
    s += ",\"lim\":";
    s += String(g_cd.lim, 6);
    s += ",\"spread\":";
    s += String(g_cd.spread, 6);
  }
  s += "}";

  jStr(s, "cal", g_calMsg);

  jKey(s, "battery");
  s += "{\"volts\":";
  s += String(battery.volts(), 2);
  s += ",\"state\":\"";
  s += battery.stateName();
  s += "\"}";

  jKey(s, "wifi");
  s += "{\"rssi\":";
  s += (int)WiFi.RSSI();
  s += ",\"retries\":";
  s += wifiHealth.retries;
  s += ",\"restores\":";
  s += wifiHealth.restores;
  s += ",\"gateway_ok\":";
  s += int(wifiHealth.proven && !wifiHealth.misses);
  s += ",\"misses\":";
  s += wifiHealth.misses;
  s += ",\"ip\":\"";
  s += (WiFi.status() != WL_CONNECTED) ? WiFi.softAPIP().toString() : WiFi.localIP().toString();
  s += "\"}}";
  return s;
}

// [API-13] Baca profil kecepatan, mode dan jarak maju simpang.
String configJson() {
  String s;
  s.reserve(360);
  s += "{";
  jInt(s, "base_speed", (int)g_baseSpeed);

  jFloat(s, "adv_cm", (float)g_advCm, 1);
  jFloat(s, "slow_scale", (float)g_slowScale, 2);
  jInt(s, "speed_profile", (int)g_speedProfile);
  jKey(s, "speed_profile_name");
  s += "\"";
  s += SPEED_PROFILES[g_speedProfile].name;
  s += "\"";
  jInt(s, "run_mode", (int)g_runMode);
  jInt(s, "start_id",g_startId);
  jInt(s, "start_step",edu::startSteps[g_startId]);
  jInt(s, "start_cp",g_startId==0 ? 0 : g_startId==5 ? 2 : 1);
  jStr(s, "controller", "Sugeno");
  s += "}";
  return s;
}
// [API-14] Terapkan pengaturan saat robot tidak menjalankan misi.
static void apiConfigWrite() {
  if (!apiAuth(true))
    return;
  if (lockedConfig()) {
    sendErr(409, "Robot sibuk");
    return;
  }
  String v;
  int m = g_runMode, id = g_startId;
  if (apiArg("run_mode", v)) {
    m = v.toInt();
    if (v != String(m) || !edu::validMode(m)) {
      sendErr(400,"Mode tidak valid");
      return;
    }
  }
  if (apiArg("start_id", v)) {
    id = v.toInt();
    if (v != String(id) || id < 0 || id >= edu::START_COUNT) {
      sendErr(400,"Posisi tidak valid");
      return;
    }
  }
  if (m != g_runMode) cancelDrive();
  g_runMode = m;
  g_startId = id;
  if (apiArg("speed_profile", v))
    applySpeedProfile((uint8_t)constrain(v.toInt(), 0, SPEED_PROFILE_COUNT - 1));
  if (apiArg("base_speed", v)) {
    g_baseSpeed = constrain((int)v.toInt(), API_BASE_SPEED_MIN, API_BASE_SPEED_MAX);
  }
  if (apiArg("adv_cm", v)) {
    g_advCm = constrain(v.toFloat(), API_ADV_MIN, API_ADV_MAX);
  }
  if (apiArg("slow_scale", v)) {
    g_slowScale = constrain(v.toFloat(), API_SLOW_MIN, API_SLOW_MAX);
  }
  sendJson(200, configJson());
}
// [API-15] Daftarkan endpoint misi, kalibrasi, CSV dan gerak manual.
void apiSetup() {
  g_web.on("/api", HTTP_GET, []() {
    if (!apiAuth(false))
      return;
    apiHeaders();
    g_web.send_P(200, "application/json", API_INDEX);
  });
  g_web.on("/api/status", HTTP_GET, []() {
    if (!apiAuth(false))
      return;
    sendJson(200, statusJson());
  });
  g_web.on("/api/config", HTTP_GET, []() {
    if (!apiAuth(false))
      return;
    sendJson(200, configJson());
  });
  g_web.on("/api/config", HTTP_PUT, apiConfigWrite);
  g_web.on("/api/config", HTTP_POST, apiConfigWrite);

  g_web.on("/api/mission/start", HTTP_POST, []() {
    if (!apiAuth(true))
      return;
    if(!permitMotion()||(g_runMode==0&&(!arenaAllowed()||g_evSent.load()!=g_evTotal))){
      checkNow=true;sendErr(409,"Periksa koneksi dan izin arena Patriot");return;
    }
    if (g_msState == MST_RUNNING || g_msState == MST_STARTING) {
      sendErr(409, "misi berjalan");
      return;
    }
    if (g_msState != MST_IDLE || g_estop || lockedConfig() || g_runMode==9) {
      sendErr(409, "Pilih mode otomatis atau tes dan RESET dahulu");
      return;
    }
    g_msReq = REQ_START;
    sendJson(202, "{\"accepted\":true}");
  });
  g_web.on("/api/mission/stop", HTTP_POST, []() {
    if (!apiAuth(true))
      return;
    missionStop();
    sendJson(200, statusJson());
  });
  g_web.on("/api/mission/reset", HTTP_POST, []() {
    if (!apiAuth(true))
      return;
    if (g_msState == MST_RUNNING || g_msState == MST_STARTING) {
      sendErr(409, "misi berjalan");
      return;
    }
    if (lockedConfig()) { sendErr(409,"Robot sibuk"); return; }
    g_msReq = REQ_RESET;
    sendJson(202, "{\"accepted\":true}");
  });

  g_web.on("/api/color/cal", HTTP_POST, []() {
    if (!apiAuth(true))
      return;
    if (g_msState == MST_RUNNING || g_msState == MST_STARTING) {
      sendErr(409, "hentikan robot");
      return;
    }
    if (lockedConfig() || g_manKeys || g_apiTtl) { sendErr(409,"Robot sibuk"); return; }
    String value;
    int id = apiInt("id", -1);
    if (!apiArg("id",value) || value != String(id) || id < 0 || id > 10) {
      sendErr(400, "id harus 0..10");
      return;
    }
    g_calId = id;
    g_msReq = REQ_COLOR_CAL;
    sendJson(202, "{\"accepted\":true}");
  });
  g_web.on("/api/color/reset", HTTP_POST, []() {
    if (!apiAuth(true))
      return;
    if (lockedConfig() || g_manKeys || g_apiTtl) { sendErr(409,"Robot sibuk"); return; }
    g_msReq = REQ_COLOR_RESET;
    sendJson(202, "{\"accepted\":true}");
  });
  g_web.on("/api/color/kal", HTTP_GET, []() {
    if (!apiAuth(false))
      return;
    String s;
    s.reserve(512);
    s += "{\"kal\":[";
    for (int k = 0; k < 9; k++) {
      if (k)
        s += ',';
      s += "{\"id\":";
      s += k;
      s += ",\"name\":\"";
      s += COLOR_NAME[k];
      s += "\",\"r\":";
      s += String(KAL[k][0], 1);
      s += ",\"g\":";
      s += String(KAL[k][1], 1);
      s += ",\"b\":";
      s += String(KAL[k][2], 1);
      s += ",\"c\":";
      s += String(KAL[k][3], 1);
      s += ",\"lim\":";
      s += String(g_colLim[k], 6);
      s += ",\"lim_exit\":";
      s += String(g_exitLim[k], 6);
      s += ",\"p95_d2\":";
      s += String(g_p95[k], 8);
      s += '}';
    }
    s += "],\"ragu\":";
    s += (unsigned long)g_colRagu;
    s += '}';
    sendJson(200, s);
  });
  g_web.on("/api/run/csv", HTTP_GET, []() {
    if (!apiAuth(false)) return;
    uint32_t run;
    uint16_t rows;
    csvInfo(run,rows);
    uint32_t start=0, end=rows, id=0;
    const bool paged=g_web.hasArg("run") || g_web.hasArg("start") || g_web.hasArg("end");
    // Beri jalan untuk STOP, manual dan perintah roda yang masih aktif.
    if (g_manKeys || g_apiTtl || g_otaBusy ||
        (g_manStamp && uint32_t(millis()-g_manStamp)<MANUAL_TIMEOUT_MS)) {
      sendErr(429,"Tunggu kontrol manual selesai"); return;
    }
    if (!paged && (g_msState==MST_RUNNING || g_msState==MST_STARTING || g_runMode==9)) {
      sendErr(409,"Gunakan unduhan bertahap dari dashboard"); return;
    }
    if (paged) {
      if (!csvNumber(g_web.arg("run"),id) || !csvNumber(g_web.arg("start"),start) ||
          !csvNumber(g_web.arg("end"),end) || end<start || end-start>CSV_PAGE) {
        sendErr(400,"Rentang CSV tidak valid"); return;
      }
      if (id!=run || end>rows) { sendErr(409,"Run berubah, unduh ulang"); return; }
    }
    const char *header="t_ms,odo_cm,ir,err,pwm_l,pwm_r,seg,step,cp,col,near,d2,c,flags,phase,enc_l,enc_r,raw_r,raw_g,raw_b,lim,spread,check,streak,tcs_ms,votes,holding,departed,relock,decision,decision_color,boot_id,run_no,start_id,battery_v\n";
    String page;
    if (paged) {
      if (!page.reserve(strlen(header)+352*(end-start))) { sendErr(503,"Memori CSV sibuk"); return; }
      if (!start) page+=header;
    } else {
      // Kompatibilitas klien lama. Dashboard dan kolektor memakai halaman terbatas.
      apiHeaders();
      g_web.setContentLength(CONTENT_LENGTH_UNKNOWN);
      g_web.send(200, "text/csv; charset=utf-8", "");
      g_web.sendContent(header);
    }
    const uint32_t streamEpoch=wifiEpoch.load();
    char line[352];
    static char block[1400];
    size_t used = 0;
    for (uint16_t i=start; i<end; ++i) {
      if (wifiEpoch.load()!=streamEpoch || !g_web.client().connected()) {
        g_web.client().stop(); return;
      }
      RunSample r;
      uint32_t sequence;
      if (!csvCopy(run,i,r,sequence)) {
        if (paged) sendErr(409,"Run berubah, unduh ulang");
        else g_web.client().stop();
        return;
      }
      char ir[8];
      for (int b = 0; b < 7; b++)
        ir[b] = ((r.bits >> b) & 1u) ? '1' : '0';
      ir[7] = '\0';
      const char *c1 = (r.colCur < COL_COUNT) ? COLOR_NAME[r.colCur] : "?";
      const char *c2 = (r.colNear < COL_COUNT) ? COLOR_NAME[r.colNear] : "?";
      int written=snprintf(line, sizeof(line), "%lu,%.1f,%s,%.1f,%d,%d,%u,%u,%u,%s,%s,%.6f,%u,%u,%s,%ld,%ld,%u,%u,%u,%.6f,%.6f,%s,%u,%lu,%u,%u,%u,%u,%s,%s,%lu,%lu,%u,%.1f\n",
               (unsigned long)r.tMs, (double)r.odoCm, ir, (double)r.err10 / 10.0, (int)r.pwmL,
               (int)r.pwmR, (unsigned)r.seg, (unsigned)r.planIdx, (unsigned)r.cp, c1, c2,
               (double)r.d2, (unsigned)r.colC, (unsigned)r.flags, r.phase, r.pulseL, r.pulseR,
               (unsigned)r.rawR, (unsigned)r.rawG, (unsigned)r.rawB,
               (double)r.limit, (double)r.spread, checkName[r.check], (unsigned)r.streak,
               (unsigned long)r.sampleMs, (unsigned)r.votes, (unsigned)r.holding,
               (unsigned)r.departed, (unsigned)r.relock, edu::decisionName(r.decision),
               r.decisionColor < COL_COUNT ? COLOR_NAME[r.decisionColor] : "?",
               (unsigned long)bootId, (unsigned long)sequence, (unsigned)r.startId, r.batteryDv/10.0);
      if (written<0 || size_t(written)>=sizeof(line)) {
        if (paged) sendErr(500,"Baris CSV terlalu panjang");
        else g_web.client().stop();
        return;
      }
      if (paged) { page+=line; continue; }
      size_t len=written;
      if (used + len > sizeof(block)) {
        g_web.sendContent(block, used);
        used=0;
      }
      memcpy(block+used,line,len);
      used+=len;
    }
    if (paged) {
      apiHeaders();
      g_web.send(200,"text/csv; charset=utf-8",page);
    } else {
      if (used) g_web.sendContent(block,used);
      g_web.sendContent("");
    }
  });

  g_web.on("/api/ml", HTTP_GET, []() {
    if (apiAuth(false))
      sendJson(200, R"({"trained":false,"used":false,"classifier":"median-RGBC-P95"})");
  });
  g_web.on("/api/drive", HTTP_POST, []() {
    if (!apiAuth(true))
      return;
    if(!permitMotion()){sendErr(409,"Koneksi belum siap");return;}
    if (g_msState != MST_IDLE || g_estop || lockedConfig() || g_runMode==9 || (g_runMode>=1 && g_runMode<=3)) {
      sendErr(409, "robot terkunci");
      return;
    }
    g_apiL = constrain(apiInt("left", 0), -API_DRIVE_MAX, API_DRIVE_MAX);
    g_apiR = constrain(apiInt("right", 0), -API_DRIVE_MAX, API_DRIVE_MAX);
    g_apiTtl = (uint32_t)constrain(apiInt("ttl_ms", API_TTL_DEFAULT), API_TTL_MIN, API_TTL_MAX);
    g_apiStamp = millis();
    sendJson(200, "{\"ok\":true}");
  });
  g_web.on("/api/gripper", HTTP_POST, []() {
    if (!apiAuth(true))
      return;
    if(!permitMotion()){sendErr(409,"Koneksi belum siap");return;}
    String a;
    if (!apiArg("action", a)) {
      sendErr(400, "butuh action");
      return;
    }
    if (lockedConfig() || g_msState!=MST_IDLE || g_estop) { sendErr(409,"Robot terkunci"); return; }
    a.toLowerCase();
    if (a!="open" && a!="close") { sendErr(400,"Aksi tidak valid"); return; }
    g_msReq = (a == "open") ? REQ_GRIP_OPEN : REQ_GRIP_CLOSE;
    sendJson(202, "{\"accepted\":true}");
  });
  g_web.on("/api/power/off", HTTP_POST, []() {
    if (!apiAuth(true))
      return;
    g_powerOff = true;
    sendJson(200, "{\"ok\":true}");
  });

  g_web.onNotFound([]() {
    if (g_web.method() == HTTP_OPTIONS) {
      apiHeaders();
      g_web.send(204);
      return;
    }
    sendErr(404, "not found");
  });
}

// =====================================================================
// JARINGAN DAN WEB
// =====================================================================
// [WEB-01] Periksa akses ke halaman operator.
bool webAuth() {
  if (g_web.authenticate(EDU_WEB_USER, EDU_OTA_PASS))
    return true;
  g_web.requestAuthentication();
  return false;
}

// [WEB-02] Hubungkan halaman utama, kontrol manual dan pembaruan OTA.
void netWebSetup() {
  static const char* nh[]={"X-EduRover"};
  g_web.collectHeaders(nh,1);
  g_web.on("/api/link",HTTP_GET,[](){
    if(!webAuth())return;
    g_web.sendHeader("Cache-Control","no-store");
    g_web.send(200,"text/plain",String(oc.url)+"\n"+oc.ssid);
  });
  g_web.on("/api/link",HTTP_POST,[](){
    if(!webAuth())return;
    if(g_web.header("X-EduRover")!="link-v1"){sendErr(403,"Gunakan panel lokal");return;}
    if(lockedConfig()||g_manKeys||g_apiTtl||netSaving){sendErr(409,"Hentikan robot dahulu");return;}
    if(g_web.arg("check")=="1"){
      checkNow=true;
      sendJson(202,"{}");return;
    }
    String ss=g_web.arg("ssid"),pw=g_web.arg("pw"),url=g_web.arg("url"),key=g_web.arg("key");
    url.trim();key.trim();while(url.endsWith("/"))url.remove(url.length()-1);
    if(!ss.length()||ss.length()>32||ss.indexOf('\n')>=0||ss.indexOf('\r')>=0||
       (pw.length()&&(pw.length()<8||pw.length()>63))||!goodURL(url)||key.length()>160||
       (!pw.length()&&ss!=oc.ssid)||(!key.length()&&url!=oc.url)){
      sendErr(400,"Periksa SSID, sandi baru, HTTPS dan kunci baru");return;
    }
    for(size_t i=0;i<key.length();i++)if(key[i]<33||key[i]>126){sendErr(400,"Gunakan token tanpa Bearer");return;}
    OnlineCfg next{};
    ss.toCharArray(next.ssid,sizeof(next.ssid));url.toCharArray(next.url,sizeof(next.url));
    strlcpy(next.pass,pw.length()?pw.c_str():oc.pass,sizeof(next.pass));
    strlcpy(next.key,key.length()?key.c_str():oc.key,sizeof(next.key));
    netSaving=true;revokeLink();cancelDrive();
    if(g_msState==MST_RUNNING||g_msState==MST_STARTING){netSaving=false;sendErr(409,"Robot aktif");return;}
    Preferences p;bool ok=p.begin("edu_link",false)&&p.putBytes("v1",&next,sizeof(next))==sizeof(next);
    p.end();
    if(!ok){netSaving=false;sendErr(500,"NVS penuh atau tidak tersedia");return;}
    sendJson(200,"{\"restart\":true}");delay(750);ESP.restart();
  });

  g_web.on("/mascot.webp", HTTP_GET, []() {
    if (!webAuth()) return;
    g_web.sendHeader("Cache-Control", "private, max-age=86400");
    g_web.send_P(200, "image/webp", reinterpret_cast<const char *>(EDU_MASCOT), sizeof(EDU_MASCOT));
  });
  g_web.on("/", HTTP_GET, []() {
    if (!webAuth())
      return;
    g_web.sendHeader("Content-Encoding", "gzip");
    g_web.sendHeader("Cache-Control", "no-cache");
    g_web.send_P(200, "text/html; charset=utf-8", reinterpret_cast<const char *>(EDU_PAGE), sizeof(EDU_PAGE));
  });
  g_web.on("/log", HTTP_GET, []() {
    if (!webAuth())
      return;
    uint32_t rd = 0;
    uint8_t tmp[128];
    String s;
    s.reserve(NetLog::SZ + 16);
    size_t n;
    while ((n = NetSerial.readFrom(rd, tmp, sizeof(tmp))) > 0) {
      for (size_t i = 0; i < n; i++)
        s += (char)tmp[i];
    }
    g_web.send(200, "text/plain; charset=utf-8", s);
  });
  g_web.on("/manual", HTTP_GET, []() {
    if (!webAuth())
      return;
    g_web.sendHeader("Content-Encoding", "gzip");
    g_web.sendHeader("Cache-Control", "no-cache");
    g_web.send_P(200, "text/html; charset=utf-8", reinterpret_cast<const char *>(EDU_PAGE), sizeof(EDU_PAGE));
  });
  g_web.on("/off", HTTP_POST, []() {
    if (!webAuth())
      return;
    g_powerOff = true;
    g_web.send(200, "text/plain", "mati");
  });
  g_web.on("/api/horn", HTTP_POST, [](){
    if (!apiAuth(true)) return;
    if (!manualReady()) { sendErr(409,"Kontrol manual terkunci"); return; }
    static uint32_t last = 0;
    uint32_t now = millis();
    if (now-last >= 450) { last = now; playSound(SND_HORN); }
    sendJson(200,"{}");
  });
  g_web.on("/k", HTTP_GET, []() {
    if (!webAuth())
      return;
    if (!manualReady()) { sendErr(409,"Aktifkan manual dan RESET dahulu"); return; }
    int sp = constrain(g_web.arg("s").toInt(), MAN_SPD_MIN_CLAMP, MAN_SPD_MAX_CLAMP);
    g_manSpd = sp;
    int turn = g_web.hasArg("turn") ? g_web.arg("turn").toInt() : 65;
    g_manTurn = constrain(turn,0,100);
    int key = g_web.arg("k").toInt();
    g_manKeys = (key == 16 || key == 32 || key == 64) ? key : (key & MAN_KEY_MASK);
    g_manStamp = millis();
    g_web.sendHeader("Cache-Control", "no-store");
    g_web.send(200, "text/plain", "ok");
  });
  g_web.on("/mode", HTTP_GET, []() {
    if (!webAuth())
      return;
    if (g_web.hasArg("m")) {
      if (lockedConfig()) {sendErr(409,"Robot sibuk"); return;}
      cancelDrive();
      g_runMode = g_web.arg("m")=="1" ? 9 : 8;
    }
    g_web.send(200,"text/plain",g_runMode==9 ? "manual" : "auto");
  });
  static bool otaComplete = false;
  g_web.on(
      "/update", HTTP_POST,
      []() {
        if (!webAuth())
          return;
        bool ok = otaComplete && !Update.hasError();
        otaComplete = false;
        g_web.sendHeader("Connection", "close");
        g_web.send(200, "text/plain", ok ? "OK - restart..." : "GAGAL");
        delay(EDU_OTA_SETTLE_MS);
        if (ok)
          ESP.restart();
        g_otaBusy = false;
      },
      []() {
        HTTPUpload &up = g_web.upload();
        if (up.status == UPLOAD_FILE_START) {
          if (!g_web.authenticate(EDU_WEB_USER, EDU_OTA_PASS))
            return;
          otaComplete = false;
          if (lockedConfig() || g_manKeys || g_apiTtl) return;
          cancelDrive();
          g_otaBusy = true;
          if (!Update.begin(UPDATE_SIZE_UNKNOWN)) g_otaBusy = false;
        } else if (up.status == UPLOAD_FILE_WRITE && Update.isRunning()) {
          Update.write(up.buf, up.currentSize);
        } else if (up.status == UPLOAD_FILE_END && Update.isRunning()) {
          otaComplete = Update.end(true);
        } else if (up.status == UPLOAD_FILE_ABORTED) {
          Update.abort();
          g_otaBusy = false;
        }
      });
  apiSetup();
  g_web.begin();
}

// Penanda event terakhir yang sudah dikirim ke server luar.


// Helper POST JSON ke endpoint Device API (/api/v1/device/*) dengan Bearer key.
// Periksa DNS dan sertifikat sebelum mengirim Bearer. Jangan mengikuti redirect.
static const char onlineCA[] PROGMEM=R"ca(-----BEGIN CERTIFICATE-----
MIIDdTCCAl2gAwIBAgILBAAAAAABFUtaw5QwDQYJKoZIhvcNAQEFBQAwVzELMAkG
A1UEBhMCQkUxGTAXBgNVBAoTEEdsb2JhbFNpZ24gbnYtc2ExEDAOBgNVBAsTB1Jv
b3QgQ0ExGzAZBgNVBAMTEkdsb2JhbFNpZ24gUm9vdCBDQTAeFw05ODA5MDExMjAw
MDBaFw0yODAxMjgxMjAwMDBaMFcxCzAJBgNVBAYTAkJFMRkwFwYDVQQKExBHbG9i
YWxTaWduIG52LXNhMRAwDgYDVQQLEwdSb290IENBMRswGQYDVQQDExJHbG9iYWxT
aWduIFJvb3QgQ0EwggEiMA0GCSqGSIb3DQEBAQUAA4IBDwAwggEKAoIBAQDaDuaZ
jc6j40+Kfvvxi4Mla+pIH/EqsLmVEQS98GPR4mdmzxzdzxtIK+6NiY6arymAZavp
xy0Sy6scTHAHoT0KMM0VjU/43dSMUBUc71DuxC73/OlS8pF94G3VNTCOXkNz8kHp
1Wrjsok6Vjk4bwY8iGlbKk3Fp1S4bInMm/k8yuX9ifUSPJJ4ltbcdG6TRGHRjcdG
snUOhugZitVtbNV4FpWi6cgKOOvyJBNPc1STE4U6G7weNLWLBYy5d4ux2x8gkasJ
U26Qzns3dLlwR5EiUWMWea6xrkEmCMgZK9FGqkjWZCrXgzT/LCrBbBlDSgeF59N8
9iFo7+ryUp9/k5DPAgMBAAGjQjBAMA4GA1UdDwEB/wQEAwIBBjAPBgNVHRMBAf8E
BTADAQH/MB0GA1UdDgQWBBRge2YaRQ2XyolQL30EzTSo//z9SzANBgkqhkiG9w0B
AQUFAAOCAQEA1nPnfE920I2/7LqivjTFKDK1fPxsnCwrvQmeU79rXqoRSLblCKOz
yj1hTdNGCbM+w6DjY1Ub8rrvrTnhQ7k4o+YviiY776BQVvnGCv04zcQLcFGUl5gE
38NflNUVyRRBnMRddWQVDf9VMOyGj/8N7yy5Y0b2qvzfvGn9LhJIZJrglfCm7ymP
AbEVtQwdpf5pLGkkeB6zpxxxYu7KyJesF12KwvhHhm4qxFYxldBniYUr+WymXUad
DKqC5JlR3XC321Y9YeRq4VzW9v493kHMB65jUr9TU/Qr6cf9tveCX4XSQRjbgbME
HMUfpIBvFSDJ3gyICh3WZlXi/EjJKSZp4A==
-----END CERTIFICATE-----
)ca";
static String serverRun;
static int deviceRequest(const char *path,const String &body){
 String url=String(oc.url)+path;
 NetworkClientSecure client;
 client.setCACert(onlineCA);
 client.setHandshakeTimeout(6);
 HTTPClient http;
 http.setConnectTimeout(5000);
 http.setTimeout(5000);
 http.setReuse(false);
 if(!http.begin(client,url))return -1;
 http.addHeader("Accept","application/json");
 http.addHeader("Authorization",String("Bearer ")+oc.key);
 int result;
 if(body.length()){
   http.addHeader("Content-Type","application/json");
   result=http.POST(body);
 }else result=http.GET();
 if(result==200 && !body.length()){
   String data=http.getString();
   cJSON *doc=cJSON_Parse(data.c_str());
   cJSON *run=cJSON_GetObjectItemCaseSensitive(doc,"run");
   const char*id=cJSON_GetStringValue(cJSON_GetObjectItemCaseSensitive(run,"id"));
   const char*out=cJSON_GetStringValue(cJSON_GetObjectItemCaseSensitive(doc,"outcome"));
   if(!out||strcmp(out,"accepted")||!cJSON_IsTrue(cJSON_GetObjectItemCaseSensitive(doc,"ok")))result=-20;
   bool allowed=result==200&&id&&strlen(id)==36&&strspn(id,"0123456789abcdefABCDEF-")==36&&cJSON_IsTrue(cJSON_GetObjectItemCaseSensitive(doc,"accepts_start"));
   if(g_msState!=MST_RUNNING&&g_msState!=MST_STARTING&&g_evSent.load()==g_evTotal)serverRun=allowed?id:"";
   runOK=allowed&&serverRun==id;
   cJSON_Delete(doc);
 }
 if(result<0){
   char why[96]={};int tls=client.lastError(why,sizeof(why));
   LOGI("[LINK] %s %d TLS %d %s heap=%u max=%u\n",path,result,tls,why,ESP.getFreeHeap(),ESP.getMaxAllocHeap());
 }
 http.end();return result;
}
static int postDeviceJson(const char *,const char *path,const String &body){
 String payload=body;
 if(serverRun.length()&&payload.endsWith("}")){
   payload.remove(payload.length()-1);payload+=",\"run\":\""+serverRun+"\"}";
 }
 int code=deviceRequest(path,payload);lastPost=code;
 if(!strcmp(path,"/start") && (code==409||code==422))runOK=false;
 if(code==401||code==403){revokeLink();lastHttp=code;netStage=5;}
 return code;
}
static bool buildDeviceReport(const EduEvent &e, const char *&path, String &body) {
  body.reserve(220);
  switch (e.type) {
    case EVT_START:
      path = "/start";
      body = "{\"started_ms\":";
      body += e.tMs;
      body += ",\"device\":\"" EDU_ROBOT_ID "\"}";
      return true;

    case EVT_FINISH:
      path = "/finish";
      body = "{\"finished_ms\":";
      body += e.tMs;
      body += ",\"device\":\"" EDU_ROBOT_ID "\"}";
      return true;

    case EVT_CP:
      path = "/events";
      body = "{\"sensor\":\"color\",\"value\":\"yellow\",\"seq\":";
      body += (e.cp > 0 ? e.cp : 1);
      body += ",\"device_seq\":";
      body += e.id;
      body += ",\"at_ms\":";
      body += e.tMs;
      body += ",\"device\":\"" EDU_ROBOT_ID "\"}";
      return true;

    case EVT_BONUS:
      path = "/events";
      body = "{\"sensor\":\"color\",\"value\":\"blue\",\"device_seq\":";
      body += e.id;
      body += ",\"at_ms\":";
      body += e.tMs;
      body += ",\"device\":\"" EDU_ROBOT_ID "\"}";
      return true;

    case EVT_PENALTY:
    case EVT_RED_CHECK:
    case EVT_RED_AVOIDED:
    case EVT_RED_VIOLATION:
    case EVT_RED_REVIEW:
      path = "/events";
      body = "{\"sensor\":\"color\",\"value\":\"red\",\"device_seq\":";
      body += e.id;
      if (e.encounter) {
        body += ",\"encounter_id\":";
        body += e.encounter;
        body += ",\"action\":\"";
        body += (e.type == EVT_RED_CHECK ? "check" : e.type == EVT_RED_AVOIDED ? "avoided" :
                 e.type == EVT_RED_VIOLATION ? "violation" : "review");
        body += "\"";
      }
      body += ",\"at_ms\":";
      body += e.tMs;
      body += ",\"device\":\"" EDU_ROBOT_ID "\"}";
      return true;

    case EVT_PICK:
      path = "/events";
      body = "{\"sensor\":\"color\",\"value\":\"purple\",\"seq\":1,\"device_seq\":";
      body += e.id;
      body += ",\"at_ms\":";
      body += e.tMs;
      body += ",\"device\":\"" EDU_ROBOT_ID "\"}";
      return true;

    case EVT_PLACE:
      path = "/events";
      body = "{\"sensor\":\"color\",\"value\":\"pink\",\"seq\":1,\"device_seq\":";
      body += e.id;
      body += ",\"at_ms\":";
      body += e.tMs;
      body += ",\"device\":\"" EDU_ROBOT_ID "\"}";
      return true;

    default: {
      const char *evName = (e.type < EVT_COUNT) ? EVT_NAME[e.type] : "event";
      path = "/telemetry";
      body = "{\"event\":\"";
      body += evName;
      body += "\",\"occurred_ms\":";
      body += e.tMs;
      body += ",\"device\":\"" EDU_ROBOT_ID "\",\"metrics\":{\"cp\":";
      body += e.cp;
      body += ",\"score\":";
      body += e.score;
      body += ",\"odo_cm\":";
      body += String(e.odoCm, 1);
      body += "}}";
      return true;
    }
  }
}

// [WEB-03] Kirim peristiwa yang belum diterima server tujuan (/api/v1/device/*).
void netReportPump() {
  const char *baseUrl = oc.url;
  if (!baseUrl[0] || WiFi.status() != WL_CONNECTED)
    return;
  static uint32_t nextTry = 0;
  static uint32_t lastTelMs = 0;
  uint32_t now = millis();
  if ((int32_t)(now - nextTry) < 0)
    return;
  if (g_manKeys || g_apiTtl || g_otaBusy) return;

  while (g_evSent < g_evTotal) {
    EduEvent e;
    if (!evGet(g_evSent + 1, e)) {
      g_evSent++;
      continue;
    }
    if(!e.arenaRun){++g_evSent;continue;}
    const char *path = "/telemetry";
    String body;
    if (!buildDeviceReport(e, path, body)) {
      g_evSent++;
      continue;
    }
    int code = postDeviceJson(baseUrl, path, body);
    if (code >= 200 && code < 300) {
      g_evSent++;
    } else if (code == 400 || code == 422) {
      // Payload ditolak permanen oleh server: lewati agar antrean tidak macet.
      LOGI("[NET] report %s ditolak HTTP %d (ev#%lu)\n", path, code, (unsigned long)e.id);
      g_evSent++;
    } else {
      LOGI("[NET] report %s gagal HTTP %d (ev#%lu), retry %dms\n",
           path, code, (unsigned long)e.id, EDU_REPORT_RETRY_MS);
      nextTry = now + EDU_REPORT_RETRY_MS;
      return;
    }
    return; // satu laporan per putaran task jaringan
  }

  // Kirim telemetri periodik ringan saat misi berjalan (tidak mengganggu antrean event).
  if (g_runMode==0 && EDU_REPORT_TELEMETRY_MS > 0 && g_msState == MST_RUNNING &&
      (now - lastTelMs) >= EDU_REPORT_TELEMETRY_MS) {
    lastTelMs = now;
    uint32_t elapsed = (now >= g_missionT0) ? (now - g_missionT0) : 0;
    String body;
    body.reserve(180);
    body = "{\"event\":\"sample\",\"occurred_ms\":";
    body += elapsed;
    body += ",\"device\":\"" EDU_ROBOT_ID "\",\"metrics\":{\"cp\":";
    body += g_cpCount;
    body += ",\"score\":";
    body += g_score;
    body += ",\"carrying\":";
    body += (g_carrying ? "true" : "false");
    body += ",\"pwm_l\":";
    body += g_dbgLeft;
    body += ",\"pwm_r\":";
    body += g_dbgRight;
    body += "}}";
    postDeviceJson(baseUrl, "/telemetry", body);
  }
}

// Ping lokal di task ESP-IDF. Callback hanya menyerahkan hasil, tanpa akses ke misi.
static int gatewayProbe(uint32_t now, uint32_t gateway) {
  static esp_ping_handle_t session=nullptr;
  static uint32_t target=0, sent=0;
  static bool waiting=false;
  static std::atomic<int> result{0};
  int sample=result.exchange(0);
  if (sample) waiting=false;
  if (waiting) return 0;
  if (target!=gateway) {
    if (session) esp_ping_delete_session(session);
    session=nullptr;
    target=gateway;
    sample=0;
    sent=now-4000;
  }
  if (!target || now-sent<4000) return sample;
  sent=now;
  if (!session) {
    esp_ping_config_t cfg=ESP_PING_DEFAULT_CONFIG();
    cfg.count=1;
    cfg.timeout_ms=900;
    cfg.interval_ms=1000;
    cfg.task_prio=1;
    ip_addr_set_ip4_u32(&cfg.target_addr,target);
    esp_ping_callbacks_t cb={};
    cb.on_ping_end=[](esp_ping_handle_t h, void *) {
      uint32_t replies=0;
      esp_ping_get_profile(h,ESP_PING_PROF_REPLY,&replies,sizeof(replies));
      result.store(replies ? 1 : -1);
    };
    if (esp_ping_new_session(&cfg,&cb,&session)!=ESP_OK) {
      session=nullptr;
      return sample;
    }
  }
  waiting=esp_ping_start(session)==ESP_OK;
  return sample;
}

static void serviceWifi() {
  static uint32_t last=0;
  uint32_t now=millis();
  if (now-last<250) return;
  last=now;
  uint32_t ip=WiFi.status()==WL_CONNECTED ? uint32_t(WiFi.localIP()) : 0;
  uint32_t gateway=ip ? uint32_t(WiFi.gatewayIP()) : 0;
  int sample=g_otaBusy ? 0 : gatewayProbe(now,gateway);
  auto action=wifiHealth.poll(now,ip,wifiEpoch.load(),sample,g_otaBusy);
  if (action==edu::WifiHealth::REJOIN) {
    LOGI("[WiFi] mencoba sambung ulang #%lu\n",(unsigned long)wifiHealth.retries);
    WiFi.reconnect();
  } else if (action==edu::WifiHealth::REBIND) {
    // Handler sudah terdaftar. Jangan panggil netWebSetup dua kali.
    g_web.client().stop();
    g_web.begin();
    ArduinoOTA.end();
    ArduinoOTA.begin();
    MDNS.addService("http","tcp",80);
    LOGI("[WiFi] layanan pulih, IP=%s\n",WiFi.localIP().toString().c_str());
  }
}

// [WEB-04] Layani Wi-Fi, OTA, HTTP dan input pada task terpisah.
static void linkWorker(void*){
 uint32_t due=0;int misses=0;
 String host=String(oc.url).substring(8);
 int slash=host.indexOf('/');if(slash>=0)host.remove(slash);
 bool clockStarted=false;
 for(;;){
   vTaskDelay(pdMS_TO_TICKS(80));
   if(g_otaBusy||netSaving)continue;
   if(!linkedNow()){revokeLink();netStage=0;due=0;continue;}
   if(!clockStarted){configTime(0,0,"time.google.com","pool.ntp.org","time.cloudflare.com");clockStarted=true;}
   if(time(nullptr)<1735689600){netStage=1;continue;}
   if(checkNow.exchange(false)||!due||int32_t(millis()-due)>=0){
     uint32_t epoch=wifiEpoch.load();
     IPAddress ip;
     if(!apiOK)netStage=2;
     int code=-21;
     if(WiFi.hostByName(host.c_str(),ip)){
       if(!apiOK)netStage=3;
       code=deviceRequest("/current-run","");
     }
     lastHttp=code;
     if(epoch!=wifiEpoch.load()||netSaving||!linkedNow()){revokeLink();due=0;continue;}
     if(code==200){
       ackTime=millis();permitEpoch=epoch;misses=0;netStage=4;apiOK=true;
     }else{
       netStage=5;
       if(++misses>=2||code==401||code==403||code==-20||g_msState!=MST_RUNNING)revokeLink();
     }
     due=millis()+(code==429?15000:code==200?5000:2500);
   }
   if(permitMotion()&&netStage==4)netReportPump();
 }
}
void netTask(void *) {
  WiFi.persistent(false);
  WiFi.onEvent([](WiFiEvent_t) { ++wifiEpoch; }, ARDUINO_EVENT_WIFI_STA_DISCONNECTED);
  WiFi.mode(WIFI_STA);
  WiFi.setHostname(EDU_HOSTNAME);
  WiFi.setSleep(false);
  WiFi.setAutoReconnect(true);
  loadOnline();
  WiFi.begin(oc.ssid,oc.pass);
  uint32_t t0 = millis();
  // Tombol dan perintah serial tetap dilayani selama menunggu WiFi.
  while (WiFi.status() != WL_CONNECTED && millis() - t0 < EDU_WIFI_TIMEOUT_MS) {
    inputPoll();
    vTaskDelay(pdMS_TO_TICKS(10));
  }
  if (WiFi.status() == WL_CONNECTED) {
    LOGI("[WiFi] tersambung ke '%s'  IP=%s  host=%s.local\n", oc.ssid,
         WiFi.localIP().toString().c_str(), EDU_HOSTNAME);
  } else {
#if EDU_AP_FALLBACK
    WiFi.mode(WIFI_AP_STA);
    WiFi.softAP(EDU_AP_SSID, EDU_AP_PASS);
    LOGI("[WiFi] AP '%s'  IP=%s\n", EDU_AP_SSID, WiFi.softAPIP().toString().c_str());
#endif
  }
  ArduinoOTA.setHostname(EDU_HOSTNAME);
  ArduinoOTA.setPassword(EDU_OTA_PASS);
  ArduinoOTA.onStart([]() { cancelDrive(); g_otaBusy = true; });
  ArduinoOTA.onError([](ota_error_t) { g_otaBusy = false; });
  ArduinoOTA.begin();
  MDNS.addService("http", "tcp", 80);
  netWebSetup();
  workerOK=xTaskCreatePinnedToCore(linkWorker,"patriot",16384,nullptr,1,nullptr,0)==pdPASS;
  wifiHealth.ip=WiFi.status()==WL_CONNECTED ? uint32_t(WiFi.localIP()) : 0;
  wifiHealth.epoch=wifiEpoch.load();
  wifiHealth.lastTry=millis();
  wifiHealth.traffic(millis());
  for (;;) {
    serviceWifi();
    if (g_otaBusy || (!lockedConfig() && !g_manKeys && !g_apiTtl)) ArduinoOTA.handle();
    g_web.handleClient();

    inputPoll();
    vTaskDelay(pdMS_TO_TICKS(EDU_NET_TICK_MS));
  }
}

// [WEB-05] Mulai task jaringan setelah perangkat siap.
void netBegin() {
  xTaskCreatePinnedToCore(netTask, "edu_net", EDU_NET_TASK_STACK, NULL, EDU_NET_TASK_PRIO, NULL,
                          EDU_NET_TASK_CORE);
}

// =====================================================================
// DAYA DAN INDIKATOR
// =====================================================================
// [DAYA-01] Rem motor, putar nada dan masuk deep sleep.
void powerOff() {
  edurover.stopMotors();
  playSound(SND_POWER_OFF);
  delay(EDU_PWROFF_SOUND_DELAY_MS);
  digitalWrite(EDU_STBY, LOW);
  esp_deep_sleep_start();
}

// [DAYA-02] Kedipkan LED untuk memeriksa indikator saat boot.
void lampTest() {
  pinMode(EDU_BATT_LED_PIN, OUTPUT);
  for (int i = 0; i < 3; i++) {
    digitalWrite(EDU_BATT_LED_PIN, EDU_BATT_LED_ACTIVE);
    edurover.setLeds(true);
    delay(150);
    digitalWrite(EDU_BATT_LED_PIN, !EDU_BATT_LED_ACTIVE);
    edurover.setLeds(false);
    delay(150);
  }
  edurover.setLeds(true);
}

// =====================================================================
// SETUP DAN LOOP
// =====================================================================
// [BOOT-01] Siapkan perangkat, baca kalibrasi dan tunggu perintah operator.


// [MISI-02] Jeda START tanpa delay. Tunggu sampel segar sebelum menggerakkan roda.
void waitStart() {
  uint32_t before = lastColorMs;
  stableColor();
  uint32_t now = millis();
  if (!permitMotion() || (g_runMode==0&&!arenaAllowed()) || g_estop || g_otaBusy) {
    missionStop();
    return;
  }
  // [LOG-06] Rekam sampel baru selama 250 ms terakhir jeda dan saat menunggu.
  if (before != lastColorMs && now - startMs + 250 >= START_DELAY_MS) {
    if (!readLine(g_lineNow)) g_lineState = "Pra START - IR gagal";
    else g_lineState = "Pra START";
    runLogRecord(true, false, false, g_colCur, nullptr);
  }
  if (now - startMs < START_DELAY_MS)
    return;
  bool fresh = lastColorMs && now - lastColorMs <= 250;
  bool pending = !fresh || g_colCur == COL_NONE;
  if (pending && now - startMs < START_DELAY_MS + 500)
    return;
  // [MISI-12] Bedakan data basi, sampel tak layak dan garis di luar pusat.
  bool ok = readLine(g_lineNow);
  unsigned bits = 0;
  for (bool b : g_lineNow) bits = bits * 2 + b;
  const char *why = nullptr;
  if (!ok) why = "STOP START - baca IR gagal";
  else if (!fresh) why = "STOP START - TCS tanpa data baru";
  else if (pending && !g_cd.valid) why = "STOP START - cek cahaya atau saturasi TCS";

  if (why) {
    g_lineState = why;
    runLogRecord(true, true, true, g_colCur, why);
    LOGI("[START] %s\n", why);
    missionStop();
    return;
  }
  nav.startProbe = pending;
  // Tanpa garis dekat pusat, pencarian dimulai tanpa izin mundur.
  nav.history = edu::readyAtStart(edu::decode(bits, nav.cfg.wide));
  g_lineState = pending ? "START cek transisi" : "START siap";
  edurover.resetDistance();
  runLogRecord(true, false, false, g_colCur, nullptr);
  lastPulse[0] = lastPulse[1] = 0;
  nav.routeTime = g_missionT0 = uncertainMs = moveMs[0] = moveMs[1] = now;
  tickMs = now - 5;
  g_msState = MST_RUNNING;
  logEvent(EVT_START, 0, 0, 0);
}
// [MISI-03] Periksa pulsa setiap roda saat diberi perintah gerak cukup besar (>= 80 PWM, 1200 ms).
bool wheelFault(int i, long count, int command, uint32_t now) {
  int threshold = nav.phase == edu::REACQUIRE ? 40 : EDU_ENC_DEAD_PWM;
  // Jeda polaritas setiap sapuan tidak boleh mereset deteksi roda macet.
  bool blanking = nav.phase == edu::REACQUIRE && nav.changingDirection;
  if (count != lastPulse[i] || (!blanking && abs(command) < threshold)) {
    lastPulse[i] = count;
    moveMs[i] = now;
  }
  return now - moveMs[i] > 1200;
}
// [MISI-04] Catat satu event dan pilih nada pada perubahan keadaan.
void reportNav() {
  if (nav.event < 0)
    return;
  int points = nav.event == EVT_BONUS ? 5 : 0;
  logEvent(nav.event, points, g_cpCount, odo());
  switch (nav.event) {
  case EVT_CP:
    playSound(g_cpCount == 1 ? SND_CP : SND_CP2);
    break;
  case EVT_BONUS:
    playSound(SND_BONUS);
    break;
  case EVT_RED_CHECK:
    break;
  case EVT_PENALTY:
    playSound(SND_PENALTY);
    break;
  case EVT_PICK:
    playSound(SND_PICK);
    break;
  case EVT_PLACE:
    playSound(SND_PLACE);
    break;
  case EVT_FINISH:
    playSound(SND_FINISH);
    break;
  }
}
// [MISI-05] Ambil satu snapshot sensor. Hanya fungsi ini menulis PWM saat misi.

namespace arena {
static_assert(edu::COUNT==29,"Outer route required");
static bool hwErr;
static int expected=1;
static bool ready=false;
// Missing or reordered blocks disable the drive before a new cycle.
static bool sequence(int step, int next){
  if(expected!=step) {
    if(ready){g_estop=true; edurover.stopMotors();}
    expected=-1;
    return false;
  }
  expected=next;
  return true;
}
struct Cycle {
  uint32_t now, previousSample;
  unsigned bits;
  bool leftSilent,rightSilent,ok,probeSample,inLost,fault,previousLate,wasRetreat;
  ColorId c;
  const char *reason,*previousLabel;
  edu::Frame f;
  edu::Phase previousPhase;
  int previousStep;
  edu::Decision prevDecision;
  edu::Pwm p;
};
static Cycle frameData{};
bool boot(int pwm,float cm,float pct) {
  if(!sequence(1,2)) return false;
  g_runLog = static_cast<RunSample *>(ps_calloc(RUN_LOG_MAX,sizeof(RunSample)));
  bootId = csvRun = esp_random() & 0x7fffffffu;
  Serial.begin(115200);
  applySpeedProfile(SPEED_PROFILE); // salin profil awal ke variabel runtime
  g_baseSpeed=constrain(pwm,API_BASE_SPEED_MIN,API_BASE_SPEED_MAX);
  g_advCm=constrain(cm,API_ADV_MIN,API_ADV_MAX);
  g_slowScale=constrain(pct/100.f,API_SLOW_MIN,API_SLOW_MAX);
  return true;
}
bool driveInit() {
  if(!sequence(2,3)) return false;
  edurover.setCountsPerCm(COUNTS_PER_CM);
  edurover.setGripperAngles(SERVO_OPEN1, SERVO_CLOSED1, SERVO_OPEN2, SERVO_CLOSED2);
  edurover.setGripperWait(SERVO_WAIT_MS);
  hwErr = !edurover.beginEncoders() || !g_runLog;
  bool mcpOk = edurover.beginLineSensors();
  if (!mcpOk || !edurover.beginMotors())
    hwErr = true;
  edurover.stopMotors();
  return true;
}
bool powerInit() {
  if(!sequence(3,4)) return false;
  lampTest();
  if (audio.begin())
    playSound(SND_POWER_ON);
  battery.begin();
  return true;
}
bool colorInitBoard() {
  if(!sequence(4,5)) return false;
  if (!edurover.beginColor())
    hwErr = true;
  if (!edurover.startBus()) hwErr = true;
  colorLoadCal();
  colorInit();
  return true;
}
bool checkHardware() {
  if(!sequence(5,6)) return false;
  if (!edurover.beginGripper())
    hwErr = true;
  hardwareOK = !hwErr;
  missionResetState();
  if (colorOK && irOK)
    strcpy(g_calMsg, "11/11 kalibrasi siap");
  if (hwErr || !irOK || !colorOK) {
    g_msState = MST_STOPPED;
    g_estop = true;
    playSound(SND_ERROR);
    snprintf(g_calMsg, sizeof g_calMsg, "%s | %d/11 kalibrasi | RESET setelah siap",
             hwErr ? "Periksa hardware" : "Lengkapi kalibrasi", __builtin_popcount(cal.mask));
  }
  return true;
}
bool route1(Point p0,Point p1,Point p2,Point p3,Point p4) {
  if(!sequence(6,7)) return false;
  const Point points[]={p0,p1,p2,p3,p4};
  for(unsigned k=0;k<sizeof(points)/sizeof(Point);k++){
    auto &w=edu::path[0+k];
    w.dir=points[k].dir; w.cm=points[k].cm;
  }
  return true;
}
bool route2(Point p0,Point p1,Point p2,Point p3,Point p4) {
  if(!sequence(7,8)) return false;
  const Point points[]={p0,p1,p2,p3,p4};
  for(unsigned k=0;k<sizeof(points)/sizeof(Point);k++){
    auto &w=edu::path[5+k];
    w.dir=points[k].dir; w.cm=points[k].cm;
  }
  return true;
}
bool route3(Point p0,Point p1,Point p2) {
  if(!sequence(8,9)) return false;
  const Point points[]={p0,p1,p2};
  for(unsigned k=0;k<sizeof(points)/sizeof(Point);k++){
    auto &w=edu::path[10+k];
    w.dir=points[k].dir; w.cm=points[k].cm;
  }
  return true;
}
bool route4(Point p0,Point p1,Point p2,Point p3,Point p4,Point p5,Point p6) {
  if(!sequence(9,10)) return false;
  const Point points[]={p0,p1,p2,p3,p4,p5,p6};
  for(unsigned k=0;k<sizeof(points)/sizeof(Point);k++){
    auto &w=edu::path[13+k];
    w.dir=points[k].dir; w.cm=points[k].cm;
  }
  return true;
}
bool route5(Point p0,Point p1,Point p2,Point p3,Point p4) {
  if(!sequence(10,11)) return false;
  const Point points[]={p0,p1,p2,p3,p4};
  for(unsigned k=0;k<sizeof(points)/sizeof(Point);k++){
    auto &w=edu::path[20+k];
    w.dir=points[k].dir; w.cm=points[k].cm;
  }
  return true;
}
bool route6(Point p0,Point p1,Point p2,Point p3) {
  if(!sequence(11,12)) return false;
  const Point points[]={p0,p1,p2,p3};
  for(unsigned k=0;k<sizeof(points)/sizeof(Point);k++){
    auto &w=edu::path[25+k];
    w.dir=points[k].dir; w.cm=points[k].cm;
  }
  return true;
}
bool website() {
  if(!sequence(12,100)) return false;
  netBegin();
  ready=true;
  return true;
}
bool service() {
  if(!sequence(100,14)) return false;
  if (g_powerOff)
    powerOff();
  if(!permitMotion() || (g_runMode==0&&!arenaAllowed())){
    if(g_msState==MST_RUNNING || g_msState==MST_STARTING || (!permitMotion()&&(g_manKeys || g_apiTtl))){
      edurover.stopMotors();missionStop();g_lineState="STOP koneksi";
    }
  }
  missionService();
  // Only the control loop writes the shared motor and lamp register.
  static bool lampOff = false;
  bool testLamp = g_runMode == 9 && g_msState == MST_IDLE && !g_estop && !g_otaBusy &&
                  !g_cancelDrive && g_manKeys == 64 && millis() - g_manStamp <= MANUAL_TIMEOUT_MS;
  if (lampOff != testLamp) {
    edurover.setLeds(!testLamp);
    lampOff = testLamp;
  }
  if (g_cancelDrive) {
    edurover.stopMotors();
    g_cancelDrive = false;
  }
  return true;
}
bool stopGate() {
  if(!sequence(14,15)) return false;
  if (g_estop || g_otaBusy || g_msState == MST_STOPPED || g_msState == MST_FINISHED) {
    edurover.stopMotors();
    if (g_msState == MST_RUNNING || g_msState == MST_STARTING)
      missionStop();
    closeStoppedRun();
    stableColor();
    readLine(g_lineNow);
    delay(2);
    {expected=100; return false;}
  }
  return true;
}
bool startGate() {
  if(!sequence(15,16)) return false;
  if (g_msState == MST_STARTING) {
    waitStart();
    {expected=100; return false;}
  }
  return true;
}
bool mode() {
  if(!sequence(16,17)) return false;
  if (g_msState == MST_RUNNING) {
    if (g_runMode>=1 && g_runMode<=3) { testLoop(); {expected=100; return false;} }
  } else {
    if (g_runMode == 9) {
    manualStep();
    delay(1);
    {expected=100; return false;}
  }
  idleStep();
    {expected=100; return false;}
  }
  return true;
}
bool clock5() {
  if(!sequence(17,18)) return false;
  frameData.now = millis();
  if (frameData.now - tickMs < 5) {
    delay(1);
    {expected=100; return false;}
  }
  tickMs = frameData.now;
  return true;
}
bool readIR() {
  if(!sequence(18,19)) return false;
  frameData.ok = readLine(g_lineNow);
  frameData.bits = 0;
  for (bool b : g_lineNow)
    frameData.bits = frameData.bits * 2 + b;
  return true;
}
bool readColor() {
  if(!sequence(19,20)) return false;
  frameData.previousSample = lastColorMs;
  frameData.c = stableColor();
  // [LOG-07] Simpan setiap bacaan baru selama tiga detik awal agar urutan
  // suara saat melewati segitiga bisa diperiksa tanpa menebak sampel yang hilang.
  frameData.probeSample = frameData.previousSample != lastColorMs &&
                     (nav.startProbe || millis() - g_missionT0 <= 3000);
  frameData.now = millis();
  // Selama IR aktif mengemudi (FOLLOW/ADVANCE/TURN/APPROACH), jangan bunuh misi hanya karena TCS ragu.
  frameData.inLost = (nav.phase == edu::LOST || nav.phase == edu::SEARCH || nav.phase == edu::BACK || nav.phase == edu::REACQUIRE);
  if (frameData.c != COL_NONE || !frameData.inLost || g_cd.valid)
    uncertainMs = frameData.now;
  return true;
}
bool encoders() {
  if(!sequence(20,21)) return false;
  long l = edurover.leftCount(), r = edurover.rightCount();
  // [ENC-04] Evaluasi kedua roda setiap siklus agar sisi yang macet terlihat.
  bool leftSilent = wheelFault(0, l, g_dbgLeft, frameData.now);
  bool rightSilent = wheelFault(1, r, g_dbgRight, frameData.now);
  frameData.f = {frameData.now, l / COUNTS_PER_CM, r / COUNTS_PER_CM, edu::decode(frameData.bits, nav.cfg.wide), frameData.c};
  frameData.leftSilent=leftSilent; frameData.rightSilent=rightSilent;
  return true;
}
bool safety() {
  if(!sequence(21,22)) return false;
  frameData.reason = nullptr;
  if (!frameData.ok) frameData.reason = "STOP baca IR gagal";
  else if (frameData.now - lastColorMs > 250) frameData.reason = "STOP data TCS kedaluwarsa";
  else if (nav.startProbe && frameData.c == COL_NONE && !g_cd.valid) frameData.reason = "STOP START - sampel TCS tidak valid";
  else if (frameData.inLost && frameData.now - uncertainMs > 1500)
    frameData.reason = "STOP sampel TCS tidak valid";
  else if (frameData.leftSilent && frameData.rightSilent) frameData.reason = "STOP tanpa pulsa kedua roda";
  else if (frameData.leftSilent) frameData.reason = "STOP tanpa pulsa kiri";
  else if (frameData.rightSilent) frameData.reason = "STOP tanpa pulsa kanan";
  frameData.fault = frameData.reason || g_estop || g_otaBusy;

  if (nav.phase == edu::GRIP && frameData.now - nav.t0 >= nav.cfg.servoMs &&
      !edurover.gripPWMOk(nav.pickCommand)) {
    edurover.stopMotors();
    g_lineState = "STOP PWM gripper";
    runLogRecord(true, true, true, frameData.c, g_lineState);
    logEvent(EVT_ERROR, 0, g_cpCount, odo());
    missionStop();
    playSound(SND_ERROR);
    {expected=100; return false;}
  }
  return true;
}
bool navigate() {
  if(!sequence(22,23)) return false;
  frameData.previousPhase = nav.phase;
  frameData.previousLabel = nav.label;
  frameData.previousStep = nav.step;
  frameData.previousLate = nav.segmentLate;
  frameData.wasRetreat = nav.retreatActive;
  frameData.prevDecision = nav.decision;
  ColorId sample = frameData.previousSample != lastColorMs ? candidateColor : COL_COUNT;
  frameData.p = nav.tick(frameData.f, frameData.fault, sample);
  // Jangan campur suara saat maju dan mundur. Pertahankan timestamp
  // sensor agar pemeriksaan TCS basi tetap berlaku tanpa jeda.
  if (frameData.wasRetreat != nav.retreatActive) resetColorVotes();
  if (frameData.reason) nav.label = frameData.reason;
  return true;
}
bool motors() {
  if(!sequence(23,24)) return false;
  if (!permitMotion() || (g_runMode==0&&!arenaAllowed()) || g_estop || g_otaBusy || g_msState != MST_RUNNING) {
    edurover.stopMotors();
    {expected=100; return false;}
  }
  edurover.drivePWM(frameData.p.l, frameData.p.r);
  return true;
}
bool gripper() {
  if(!sequence(24,25)) return false;
  if (nav.servo > 0)
    edurover.servoPair(SERVO_CLOSED1, SERVO_CLOSED2);
  if (nav.servo < 0)
    edurover.servoPair(SERVO_OPEN1, SERVO_OPEN2);
  return true;
}
// Directionless encoders require the PWM from the preceding sampling interval.
struct RedMotion {
  float left, right, backL, backR, forwardL, forwardR;
  uint32_t started;
  bool turning, reversed;

  int sample(float l, float r, int pwmL, int pwmR, bool neutral, bool forkTurn,
             bool relocked, bool ended, uint32_t now) {
    float dl = fmaxf(0, l-left), dr = fmaxf(0, r-right);
    left = l;
    right = r;
    if (ended || now-started > 10000) return EVT_RED_REVIEW;
    if (!turning && pwmL < 0 && pwmR < 0) {
      backL += dl;
      backR += dr;
      reversed = true;
    }
    if (!reversed && pwmL > 0 && pwmR > 0) {
      forwardL += dl;
      forwardR += dr;
      // Require both wheels to travel past red onto stable black/white.
      if (neutral && fminf(forwardL, forwardR) >= 2.f) return EVT_RED_VIOLATION;
    }
    if (forkTurn && (backL+backR)*0.5f >= RED_BACK_MIN_CM && fminf(backL,backR)>0)
      turning = true;
    if (turning && relocked) return EVT_RED_AVOIDED;
    return -1;
  }
};
static RedMotion redMotion;
void reportRedMotion() {
  const auto &f = frameData.f;
  if (activeRed) {
    int outcome = redMotion.sample(f.l, f.r, g_dbgLeft, g_dbgRight,
      f.color == COL_WHITE || f.color == COL_BLACK,
      frameData.previousPhase == edu::AVOID && nav.phase == edu::TURN,
      frameData.previousPhase == edu::TURN && nav.decision == edu::EXIT_OK,
      frameData.fault || nav.event == EVT_FINISH ||
      nav.phase == edu::HALT, f.ms);
    if (outcome >= 0) logEvent(outcome, 0, g_cpCount, odo());
  }
  // Observe red even when a locked navigation phase keeps moving straight.
  static bool observed = false;
  if (f.color == COL_WHITE || f.color == COL_BLACK) observed = false;
  bool independent = !activeRed && !observed && !nav.redLocked && !frameData.fault &&
    nav.event < 0 && f.color == COL_RED && frameData.p.l > 0 && frameData.p.r > 0;
  if (activeRed && nav.event == EVT_RED_CHECK) nav.event = -1;
  if (nav.event == EVT_RED_CHECK || independent) {
    observed = true;
    if (independent) logEvent(EVT_RED_CHECK, 0, g_cpCount, odo());
    redMotion = {};
    redMotion.left = f.l;
    redMotion.right = f.r;
    redMotion.started = f.ms;
  }
}
bool report() {
  if(!sequence(25,26)) return false;
  reportRedMotion();
  g_dbgLeft = frameData.p.l;
  g_dbgRight = frameData.p.r;
  g_dbgErr = nav.last;
  g_dbgCorr = nav.steer.valid ? nav.steer.u : 0;
  g_cpCount = g_seg = nav.cp;
  g_carrying = nav.carrying;
  g_planIdx = nav.step;
  g_lineState = nav.label;
  reportNav();
  return true;
}
bool record() {
  if(!sequence(26,27)) return false;
  // Rekam pergantian fase termasuk pengereman dan sampel TCS selama pemulihan.
  bool recovering = nav.phase == edu::LOST || nav.phase == edu::BACK || nav.phase == edu::SEARCH;
  bool searchSample = recovering && frameData.previousSample != lastColorMs &&
                      frameData.now-g_runLogLastMs >= 60 && g_runLogN < RUN_LOG_MAX-500;
  // Simpan transisi singkat BRAKE/SETTLE/VERIFY walau berada dalam fase TURN.
  bool maneuverSample = nav.segmentLate != frameData.previousLate || nav.step != frameData.previousStep ||
                        ((frameData.previousPhase == edu::TURN || nav.phase == edu::TURN) &&
                         frameData.previousLabel != nav.label);
  bool recoveryChange = ((nav.retreatActive || frameData.wasRetreat) && frameData.previousLabel != nav.label) ||
                        (frameData.previousPhase != nav.phase &&
                         (nav.phase == edu::REACQUIRE || frameData.previousPhase == edu::REACQUIRE));
  // Rekam setiap tick hanya pada jendela kritis keluar angka 8.
  // Maksimal 48 sampel ekstra per run, tanpa mengubah periode dasar CSV.
  bool figSample = nav.figPivot && frameData.now-nav.t0 < 240 && figSamples<48;
  if (figSample) ++figSamples;
  bool evidence = frameData.prevDecision != nav.decision &&
                  (nav.pinkTurn() || nav.decision == edu::CP2_CENTER ||
                   nav.decision == edu::PAD_PASS || nav.decision == edu::PAD_REALIGN ||
                   nav.decision == edu::PAD_FORK || nav.decision == edu::PAD_LIMIT ||
                   nav.decision == edu::BLUE_REPEAT);
  bool milestone = nav.step != frameData.previousStep || nav.event >= 0 || nav.servo != 0 ||
                   (frameData.previousPhase != nav.phase && (nav.phase == edu::ALIGN ||
                    nav.phase == edu::GRIP || nav.phase == edu::RETURNING)) || evidence;
  bool transition = frameData.previousPhase != nav.phase || recoveryChange || maneuverSample ||
                    (nav.phase == edu::RETURNING && nav.label != frameData.previousLabel) ||
                    lastCheck != nav.rechecking;
  runLogRecord(figSample || frameData.probeSample || searchSample, transition, milestone, frameData.c, nullptr);
  lastCheck = nav.rechecking;
  return true;
}
bool finish() {
  if(!sequence(27,100)) return false;
  if (nav.phase == edu::HALT) {
    LOGI("[STOP] %s\n", nav.label);
    logEvent(EVT_ERROR, 0, g_cpCount, odo());
    missionStop();
    playSound(SND_ERROR);
  } else if (nav.phase == edu::DONE) {
    g_missionT1 = frameData.now;
    g_msState = MST_FINISHED;
    g_apiTtl = 0;
    g_estop = true;
  }
  return true;
}
uint32_t ragu(){return g_colRagu;}
int color(){return int(g_colCur);}
int step(){return nav.step;}
int score(){return g_score;}
int checkpoint(){return g_cpCount;}
float distance(){return odo();}
bool carrying(){return g_carrying;}
bool finished(){return g_msState==MST_FINISHED;}
}

