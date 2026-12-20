#pragma once
// =====================================================================
// STATE BERSAMA
// Tipe enum, variabel global, dan makro log yang dipakai lintas modul.
// =====================================================================

#include <Arduino.h>
#include "config.h"


// ---------------------------------------------------------------------
// WARNA LANDMARK
// Urutan nilai dipakai sebagai indeks tabel kalibrasi; jangan diubah.
// ---------------------------------------------------------------------
enum ColorId : uint8_t {
  COL_WHITE, COL_PURPLE, COL_PINK, COL_RED, COL_BLUE, COL_YELLOW, COL_GREEN, COL_BLACK, COL_DARK, COL_NONE, COL_COUNT
};

// ---------------------------------------------------------------------
// STATUS MISI
// Alur: IDLE -> STARTING -> RUNNING -> FINISHED atau STOPPED.
// STOPPED bisa dicapai dari STARTING maupun RUNNING.
// ---------------------------------------------------------------------
enum MissionState : uint8_t { MST_IDLE, MST_RUNNING, MST_FINISHED, MST_STOPPED, MST_STARTING };
static const char* const MST_NAME[] = {"idle", "running", "finished", "stopped", "starting"};

/**
 * Permintaan yang dikirim task jaringan ke loop utama lewat g_msReq.
 * Nilai angka dipertahankan karena menjadi kontrak internal antar-core.
 */
enum MissionReq : uint8_t {
  REQ_NONE        = 0, // tidak ada permintaan
  REQ_START       = 1, // mulai misi
  REQ_RESET       = 3, // reset state misi ke IDLE
  REQ_GRIP_OPEN   = 4, // buka gripper
  REQ_GRIP_CLOSE  = 5, // tutup gripper
  REQ_COLOR_CAL   = 6, // kalibrasi warna (indeks di g_calId)
  REQ_COLOR_RESET = 7  // kembalikan kalibrasi warna ke bawaan
};

// ---------------------------------------------------------------------
// EVENT MISI
// ---------------------------------------------------------------------
enum EvtType : uint8_t {
  EVT_START, EVT_CP, EVT_BONUS, EVT_PENALTY, EVT_PICK, EVT_PLACE, EVT_FINISH, EVT_STOP,
  EVT_ERROR,   // kegagalan mekanis/logika yang butuh perhatian operator
  EVT_RED_CHECK, EVT_RED_AVOIDED, EVT_RED_VIOLATION, EVT_RED_REVIEW,
  EVT_COUNT
};
static const char* const EVT_NAME[EVT_COUNT] = {
  "start", "checkpoint", "bonus", "penalty", "pick", "place", "finish", "stop",
  "error", "red_check", "red_avoided", "red_violation", "red_review"
};

struct EduEvent {
  bool arenaRun;
  uint32_t encounter;
  uint32_t id;
  uint32_t tMs;    // ms sejak awal misi
  uint8_t  type;   // EvtType
  uint8_t  cp;     // jumlah checkpoint saat event terjadi
  int8_t   pts;    // poin event (+5 bonus, -5 penalti)
  int16_t  score;  // akumulasi skor setelah event
  float    odoCm;  // odometri saat event (cm)
};

// ---------------------------------------------------------------------
// MAKRO LOG
// LOGI selalu aktif, LOGD hanya saat DEBUG_LOG. Format string sengaja
// dipertahankan agar tool pembaca log eksternal tetap cocok.
// ---------------------------------------------------------------------
#define LOGI(...) Serial.printf(__VA_ARGS__)
#if DEBUG_LOG
  #define LOGD(...) Serial.printf(__VA_ARGS__)
#else
  #define LOGD(...) ((void)0)
#endif

// ---------------------------------------------------------------------
// STATE JARINGAN, OTA, DAN KONTROL MANUAL
// volatile: ditulis task jaringan (core 0), dibaca loop utama (core 1).
// ---------------------------------------------------------------------
extern volatile bool     g_otaBusy;   // true selama OTA berjalan; motor dihentikan
extern volatile bool     g_powerOff;  // true = minta deep sleep
extern volatile uint8_t  g_manKeys;   // bitmask tombol manual
extern volatile int      g_manSpd;    // PWM kecepatan manual
extern volatile uint32_t g_manStamp;  // millis() perintah manual terakhir

// ---------------------------------------------------------------------
// STATE MISI
// volatile: g_msState, g_msReq, g_calId, g_estop, g_api* ditulis task
// jaringan. g_calMsg dan g_score dibaca task jaringan saat menyusun JSON.
// ---------------------------------------------------------------------
extern volatile uint8_t  g_msState;   // MissionState
extern volatile uint8_t  g_msReq;     // MissionReq
extern volatile int      g_calId;     // indeks warna yang dikalibrasi
extern char              g_calMsg[140]; // pesan hasil kalibrasi untuk dashboard
extern volatile bool     g_estop;     // true = hentikan gerak seketika
extern volatile int      g_apiL, g_apiR;       // perintah drive dari REST API
extern volatile uint32_t g_apiStamp, g_apiTtl; // waktu dan masa berlaku perintah
extern volatile uint32_t g_missionT0, g_missionT1; // millis() awal dan akhir misi
extern volatile int      g_score;     // akumulasi skor
extern volatile bool     g_carrying;  // true = gripper sedang membawa objek

// ---------------------------------------------------------------------
// STATE SENSOR GARIS, FUZZY, DAN RUTE
// Hanya dipakai loop utama (core 1), jadi tidak perlu volatile.
// ---------------------------------------------------------------------
extern uint8_t g_seg;          // indeks segmen rute aktif (0..2)
extern uint8_t g_planIdx;      // langkah berikutnya pada segmen aktif
extern uint8_t g_cpCount;      // jumlah checkpoint yang sudah dilewati
extern bool g_lineNow[7];      // pembacaan sensor garis terkini (1 = hitam)
extern const char* g_lineState; // label status garis untuk debug
extern float g_dbgErr;         // error garis terakhir untuk debug
extern float g_dbgCorr;        // koreksi kemudi terakhir untuk debug
extern int   g_dbgLeft, g_dbgRight; // perintah PWM terakhir untuk debug
extern volatile int  g_baseSpeed;    // PWM kecepatan dasar (bisa diubah dari web)
extern volatile float g_advCm;       // cm maju sebelum pivot di simpang
extern volatile float g_slowScale;   // faktor kecepatan di segmen awal

// Alias agar ekspresi lama tetap terbaca.
#define BASE_SPEED g_baseSpeed

// ---------------------------------------------------------------------
// ODOMETRI
// ---------------------------------------------------------------------
/**
 * Jarak tempuh rata-rata kedua roda sejak reset (cm).
 *
 * @return jarak dalam cm; 0 bila odometri baru di-reset
 * @note  Didefinisikan di file utama karena membutuhkan objek edurover
 *        yang lengkap (rover_hw.h).
 */
float odo();

// ---------------------------------------------------------------------
// EVENT MISI
// ---------------------------------------------------------------------
/**
 * Catat satu event misi, perbarui skor, dan cetak ke log.
 *
 * @param type   EvtType
 * @param pts    poin (+5 bonus, -5 penalti, 0 untuk event netral)
 * @param cp     jumlah checkpoint saat event
 * @param odoCm  odometri saat event (cm)
 * @note  Aman dipanggil dari loop utama; buffer dilindungi critical section.
 */
void logEvent(uint8_t type, int pts, uint8_t cp, float odoCm);

/** Ambil event berdasarkan id (1-based). False bila id sudah keluar buffer. */
bool evGet(uint32_t id, EduEvent& out);

/** Total event yang pernah dicatat sejak boot (monotonic). */
extern volatile uint32_t g_evTotal;

/** Bentuk JSON satu event untuk endpoint report. */
String evJson(const EduEvent& e);

