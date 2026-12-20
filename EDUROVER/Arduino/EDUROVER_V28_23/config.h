#pragma once
// =====================================================================
// KONFIGURASI
// Satu sumber kebenaran untuk versi, jaringan, pin, polaritas, dan tuning.
// Mengubah nilai di file ini berarti mengubah perilaku robot.
// =====================================================================


// ---------------------------------------------------------------------
// VERSI
// Dipakai di judul dashboard, endpoint /api, dan log boot supaya tidak
// ada nomor versi berbeda antar tempat.
// ---------------------------------------------------------------------
#define EDU_FW_NAME         "EDUROVER"
#define EDU_FW_VERSION      "V28.23"
#define EDU_FW_VERSION_NUM  28
#define EDU_FW_VERSION_NUM_S "28"

// ---------------------------------------------------------------------
// JARINGAN, OTA, DAN IDENTITAS ROBOT
// Kredensial (SSID, password, user web) ada di secrets.h.
// ---------------------------------------------------------------------
#include "secrets.h"


#define EDU_HOSTNAME "edurover"
#define EDU_ROBOT_ID "edurover-mitra"
#define EDU_WIFI_TIMEOUT_MS     15000         // ms, batas tunggu STA sebelum fallback AP
#define EDU_AP_FALLBACK         1             // 1 = hidupkan access point bila STA gagal
#define EDU_NET_MIRROR_USB      1             // 1 = log web ikut ditulis ke USB serial
#define EDU_NET_USB_NOBLOCK     1             // 1 = tulis USB non-blocking (hindari loop macet)
#define EDU_NETLOG_SZ           24576         // byte, ring buffer log untuk endpoint /log (muat 1 run penuh)
#define EDU_NET_TASK_STACK      8192          // byte, stack task jaringan
#define EDU_NET_TASK_PRIO       1
#define EDU_NET_TASK_CORE       0             // core 0 khusus task jaringan
#define EDU_NET_TICK_MS         2             // ms, jeda loop task jaringan
#define EDU_OTA_SETTLE_MS       300           // ms, jeda sebelum restart setelah upload OTA
// EDU_REPORT_URL ditetapkan di secrets.h
// EDU_REPORT_API_KEY ditetapkan di secrets.h
#define EDU_REPORT_TELEMETRY_MS 1000          // ms, periode kirim POST /telemetry saat misi berjalan (0 = nonaktif)
#define EDU_REPORT_TIMEOUT_MS   1500          // ms, timeout koneksi dan baca HTTP report
#define EDU_REPORT_RETRY_MS     3000          // ms, jeda sebelum mengulang kirim event
#define EDU_EV_MAX              32            // jumlah event terakhir yang disimpan di RAM
#define EDU_EV_JSON_RESERVE     180           // byte, reservasi String untuk satu event JSON
#define EDU_STATUS_JSON_RESERVE 1000          // byte, reservasi String status JSON
constexpr uint16_t RUN_LOG_MAX       = 2000;  // sampel tetap, termasuk cadangan transisi dan penutup
constexpr unsigned long RUN_LOG_PERIOD_MS = 100; // ms, periode rekam telemetri run

// ---------------------------------------------------------------------
// PIN DAN ALAMAT I2C (EDUROVER V4)
// Perhatikan dua domain penomoran berbeda:
//   * PIN GPIO ESP32-S3 : PWM, STBY, encoder, servo, I2S, ADC baterai
//   * BIT MCP23017      : arah motor (IN1/IN2) dan LED indikator
// Motor driver tidak dihubungkan langsung ke GPIO; arah putaran ditulis
// ke register GPIOA MCP23017, sedangkan kecepatan lewat PWM ESP32.
// ---------------------------------------------------------------------
#define EDU_SDA_PIN         2     // GPIO, I2C SDA
#define EDU_SCL_PIN         1     // GPIO, I2C SCL
#define EDU_MCP_ADDR        0x20  // alamat I2C MCP23017
#define EDU_TCS_ADDR        0x29  // alamat I2C TCS34725
#define EDU_I2C_HZ          400000 // Hz, clock I2C fast-mode

// Register I2C yang dipakai langsung (tanpa library).
#define EDU_MCP_GPIOB_REG   0x13  // MCP23017: register GPIOB (7 sensor garis)
// TCS empat kabel. LED modul selalu menyala, INT tidak disambungkan.
#define EDU_TCS_CMD_REG     0xB3  // STATUS, lalu C/R/G/B dengan auto increment
#define EDU_TCS_READ_BYTES  9
#define EDU_MCP_GPIOA_REG   0x12
#define EDU_BUS_TIMEOUT_MS  2
#define EDU_IR_MAX_AGE_US   10000

// Tombol dan perilaku start.
#define EDU_START_BTN_PIN   0     // GPIO, tombol BOOT: tekan singkat = START/STOP, tahan = RESET
#define EDU_BTN_DEBOUNCE_MS 30    // ms, waktu debounce tombol
#define EDU_BTN_LONG_MS     1500  // ms, ambang tekan lama untuk RESET
#define EDU_API_AUTH_READ   0     // 1 = endpoint GET juga butuh autentikasi

// Polaritas dan pemetaan sensor garis.
#define EDU_LINE_ACTIVE      HIGH // level logika sensor saat membaca hitam (diagnostik sebelum kalibrasi)
#define EDU_LINE_REVERSED    0    // 1 = urutan sensor dibalik (IR7 di indeks 0)
#define EDU_LINE_MAP         {1, 2, 3, 4, 5, 6, 7} // bit GPIOB untuk IR1..IR7
#define EDU_LINE_PULLUP      1    // 1 = aktifkan pull-up internal MCP23017
#define EDU_ENC_PULLUP       1    // 1 = aktifkan pull-up internal pin encoder
#define EDU_MCP_LED_MASK     0x03 // bit GPIOA untuk LED indikator (bit 0 dan 1)
#define EDU_MCP_LED_ACTIVE_HIGH 1 // 1 = LED menyala saat bit bernilai 1



// Motor: PWM dan STBY adalah GPIO, IN1/IN2 adalah bit MCP23017.
#define EDU_STBY        17  // GPIO, enable driver motor (HIGH = aktif)
#define EDU_A_PWM       16  // GPIO, PWM motor A
#define EDU_A_IN1_BIT   3   // bit MCP23017 GPIOA, arah motor A
#define EDU_A_IN2_BIT   2   // bit MCP23017 GPIOA, arah motor A
#define EDU_A_ENC_A     15  // GPIO, encoder A kanal A
#define EDU_A_ENC_B     14  // GPIO, encoder A kanal B

#define EDU_B_PWM       18  // GPIO, PWM motor B
#define EDU_B_IN1_BIT   4   // bit MCP23017 GPIOA, arah motor B
#define EDU_B_IN2_BIT   5   // bit MCP23017 GPIOA, arah motor B
#define EDU_B_ENC_A     38  // GPIO, encoder B kanal A
#define EDU_B_ENC_B     39  // GPIO, encoder B kanal B

#define EDU_SWAP_SIDES  1   // 1 = MOT[0] dipasang di sisi kanan robot
#define EDU_INV_A       1   // 1 = polaritas motor A dibalik
#define EDU_INV_B       0   // 1 = polaritas motor B dibalik

#define EDU_MOTOR_PWM_HZ    20000 // Hz, frekuensi PWM motor (di atas ambang dengar)
#define EDU_MOTOR_PWM_BITS  8     // resolusi PWM motor (0..255)

// Servo gripper.
// --- Gripper: dua servo MG90S ---
// Dua servo terpasang berhadapan. Masing-masing memakai sudut tersendiri.
// Periksa SERVO_OPEN1/2 dan SERVO_CLOSED1/2 di bagian [SET-01].
// GPIO7 dan GPIO8 bebas: I2C di GPIO2/1, motor PWM di GPIO16/18,
// encoder di GPIO14/15/38/39, I2S di GPIO40-42, ADC baterai di GPIO5,
// LED di GPIO6, tombol BOOT di GPIO0. GPIO8 TIDAK dipakai I2C di board ini.
#define EDU_SERVO_PIN     7    // GPIO, sinyal servo 1 (MG90S)
#define EDU_SERVO2_PIN    8    // GPIO, sinyal servo 2 (MG90S)
#define EDU_SERVO_HZ      50   // Hz, periode 20 ms
#define EDU_SERVO_PWM_BITS 14  // resolusi PWM servo
#define EDU_SERVO_US_MIN  500  // us, pulsa untuk 0 derajat
#define EDU_SERVO_US_SPAN 1900 // us, rentang pulsa 0..180 derajat
#define EDU_SERVO_DEG_MAX 180  // derajat, batas sudut servo
#define EDU_SERVO_PERIOD_US 20000 // us, periode 50 Hz
#define EDU_SERVO_PWM_MAX 16383   // 2^14 - 1, nilai duty maksimum

// Speaker I2S (MAX98357A).
#define EDU_I2S_ORDER     0    // pilihan urutan pin: 0, 1, atau 2 (sesuai wiring)
#define EDU_SPK_PIN1      40   // GPIO
#define EDU_SPK_PIN2      41   // GPIO
#define EDU_SPK_PIN3      42   // GPIO
#if EDU_I2S_ORDER == 0
  #define EDU_I2S_LRC  EDU_SPK_PIN1
  #define EDU_I2S_BCLK EDU_SPK_PIN2
  #define EDU_I2S_DIN  EDU_SPK_PIN3
#elif EDU_I2S_ORDER == 1
  #define EDU_I2S_BCLK EDU_SPK_PIN1
  #define EDU_I2S_LRC  EDU_SPK_PIN2
  #define EDU_I2S_DIN  EDU_SPK_PIN3
#else
  #define EDU_I2S_DIN  EDU_SPK_PIN1
  #define EDU_I2S_BCLK EDU_SPK_PIN2
  #define EDU_I2S_LRC  EDU_SPK_PIN3
#endif
#define EDU_VOLUME        75    // persen, 0..100
#define EDU_AUDIO_RATE    16000 // Hz, sample rate sintesis nada

// Monitor baterai (pembagi tegangan + zener proteksi).
#define EDU_VBAT_ADC_PIN   5      // GPIO, masukan ADC
#define EDU_BATT_LED_PIN   6      // GPIO, LED indikator baterai
#define EDU_BATT_LED_ACTIVE HIGH  // level LED saat menyala
#define EDU_BATT_LED_NOBATT 1     // 1 = LED berkedip saat baterai tidak terpasang
#define EDU_VBAT_RTOP      10000.0f // ohm, resistor atas pembagi
#define EDU_VBAT_RBOT      3300.0f  // ohm, resistor bawah pembagi
#define EDU_VBAT_CAL       1.23f    // faktor koreksi hasil ukur (tanpa satuan)
#define EDU_VBAT_WARN      10.5f    // volt, ambang baterai lemah
#define EDU_VBAT_CRIT      9.6f     // volt, ambang baterai kritis
#define EDU_VBAT_HYST      0.3f     // volt, histeresis saat naik status
#define EDU_VBAT_PRESENT   6.0f     // volt, di bawah ini dianggap tanpa baterai
#define EDU_BATT_ALARM     1        // 1 = bunyikan alarm baterai lemah
#define EDU_BATT_ADC_SAMPLES 8      // jumlah sampel ADC per pembacaan
#define EDU_BATT_FILTER    0.05f    // koefisien filter low-pass tegangan
#define EDU_BATT_SAMPLE_MS 100      // ms, periode sampling baterai
#define EDU_BATT_TICK_MS   20       // ms, periode loop task baterai
#define EDU_BATT_STACK     3072     // byte, stack task baterai
#define EDU_BATT_PRIO      1
#define EDU_ALARM_CRIT_MS  10000UL  // ms, jeda ulang alarm saat kritis
#define EDU_ALARM_WARN_MS  60000UL  // ms, jeda ulang alarm saat lemah
#define EDU_ALARM_FORCE_MS 100000UL // ms, jarak waktu untuk memaksa alarm pertama
#define EDU_LED_WARN_HALF_MS 500    // ms, setengah periode kedip LED saat lemah (1 Hz)
#define EDU_LED_CRIT_HALF_MS 100    // ms, setengah periode kedip LED saat kritis (5 Hz)
#define EDU_LED_NOBATT_PERIOD_MS 1500 // ms, periode kedip saat tanpa baterai
#define EDU_LED_NOBATT_PULSE_MS  100  // ms, lebar pulsa saat tanpa baterai
#define EDU_PWROFF_SOUND_DELAY_MS 1500 // ms, jeda agar nada mati selesai sebelum sleep

// Sensor warna TCS34725.
#define EDU_TCS_INTEG       TCS34725_INTEGRATIONTIME_24MS  // 10 siklus = 24 ms, maks 10240 counts (AUDIT P0-2)
#define EDU_TCS_GAIN        TCS34725_GAIN_16X              // penguatan
// Jeda polling >= waktu integrasi (24 ms) agar tidak membaca sampel ganda.
#define EDU_TCS_POLL_US     25000  // us, jeda minimum antar pembacaan

// ---------------------------------------------------------------------
// PID KECEPATAN RODA
// Loop tertutup per roda: feed-forward + PI pada kecepatan terukur.
// ---------------------------------------------------------------------
#define EDU_MAX_CPS        1500.0f // counts/s, kecepatan roda skala penuh
#define EDU_SPD_KP         0.60f   // gain proporsional
#define EDU_SPD_KI         3.00f   // gain integral
#define EDU_SPD_FF         1.00f   // gain feed-forward
#define EDU_MIN_PWM        30      // PWM minimum yang efektif menggerakkan motor
#define EDU_SPD_PERIOD_MS  10      // ms, periode update PID kecepatan
#define EDU_SPD_FILTER     0.5f    // koefisien filter low-pass kecepatan terukur
#define EDU_SPD_I_LIMIT    0.30f   // batas kontribusi integral
#define EDU_SPD_CORR_LIMIT 0.35f   // batas keluaran di atas feed-forward
#define EDU_SPD_DT_MAX_S   0.05f   // s, batas dt integral agar tidak melonjak
#define EDU_SPD_CMD_EPS    0.01f   // ambang perintah dianggap nol
#define EDU_ENC_DEAD_PWM   80      // PWM minimum untuk uji encoder mati
#define EDU_ENC_DEAD_CPS   8.0f    // counts/s, di bawah ini dianggap tidak berputar
#define EDU_ENC_DEAD_MS    800     // ms, durasi sebelum encoder dinyatakan mati
#define EDU_ENC_REVIVE_CPS 20.0f   // counts/s, di atas ini encoder dianggap hidup lagi

// Deteksi core Arduino ESP32 (3.x memakai API LEDC/I2S baru).
#if defined(ESP_ARDUINO_VERSION_MAJOR) && ESP_ARDUINO_VERSION_MAJOR >= 3
  #define EDU_CORE3 1
#else
  #define EDU_CORE3 0
#endif

// ---------------------------------------------------------------------
// MODE OPERASI
// ---------------------------------------------------------------------
#define TEST_MODE   0   // 0 = misi | 1 = tes warna | 2 = tes sensor IR | 3 = tes servo | 8 = ikuti garis saja | 9 = manual
#define DEBUG_LOG   1   // 1 = cetak log [jn] dan log debug lain ke serial

// [SET-01] Profil dasar untuk kemudi fuzzy.
#define SPEED_PROFILE 0 // mulai pelan saat menguji simpang
struct SpeedProfile {const char* name;int base;};
constexpr int SPEED_PROFILE_COUNT=3;
constexpr SpeedProfile SPEED_PROFILES[]={{"pelan",105},{"sedang",130},{"acuan",160}};
// Pemulihan setelah garis hilang. Jarak adalah rata-rata perjalanan kedua roda.
// Kendali gerak otonom. PWM per 5 ms, jeda polaritas, jendela encoder.
constexpr int DRIVE_STEP_PWM = 12;
constexpr int LATE_TRACK_BASE = 85; // Laju dasar saat mencari acuan ruas berikutnya.
// V28.21. Parameter lokal angka 8 dan filter kedipan pada ruas pendek.
constexpr float FIG_ENTRY_CM = 6.f, FIG_MIN_TURN_CM = .7f;
constexpr uint32_t FIG_MIN_TURN_MS = 90, ZERO_CONFIRM_MS = 15;
// Hanya belok masuk pink saat membawa objek. Odometri absolut roda,
// bukan sudut. Run 29/30 mengunci terlalu awal pada 1,3 dan 1,7 cm.
constexpr float DROP_CLEAR_CM = 2.5f, DROP_TURN_MIN_CM = 4.5f;
constexpr float DROP_WHEEL_MIN_CM = 2.5f, DROP_TURN_MAX_CM = 8.6f;
constexpr uint32_t DROP_TURN_MIN_MS = 230, DROP_TURN_MAX_MS = 950;
constexpr float PAD_RETURN_LIMIT_CM = 20.2f;
// V28.23. Jarak pulsa absolut per roda, bukan estimasi sudut.
constexpr float CP2_SWEEP_MIN_CM = 7.f, CP2_SWEEP_MAX_CM = 13.f, CP2_WHEEL_MIN_CM = 4.f;
constexpr uint32_t CP2_SWEEP_MIN_MS = 300, CP2_SWEEP_MAX_MS = 850;
constexpr float PAD_REALIGN_CM = 1.2f, PAD_HOLD_DRIFT_CM = 1.5f;
constexpr uint32_t PAD_REALIGN_MS = 180, PAD_BRAKE_MS = 90, PAD_START_MAX_MS = 250;
constexpr uint32_t DIR_PAUSE_MS = 5, BALANCE_MS = 40;
constexpr float GAP_TRANSITION_CM = 3.5f, GAP_BLACK_CM = 4.f;
constexpr float GAP_MARKER_CM = 4.5f;
constexpr float BACK_MAX_CM = 3.5f, BACK_EDGE_CM = 1.5f, BACK_REARM_CM = 4.f;
// TCS di belakang bar IR. Saat mundur TCS lebih dulu mencapai garis.
// Pusat chip TCS sekitar 20 mm dari bar IR. Header 29,5 mm bukan pusat optik.
constexpr float BACK_TCS_TO_IR_CM = 2.0f;
// Tambahan hanya dengan bukti hitam baru, masih di ruas yang telah dilewati.
constexpr float BACK_GUIDED_CM = 4.5f, BACK_EXTRA_CM = 1.5f;
constexpr float FORK_PROBE_CM = 2.f;
constexpr uint32_t FORK_SETTLE_MS = 40, FORK_PROBE_MS = 300;
constexpr int BACK_PWM = 65, BACK_HINT_PWM = 56, BACK_LINE_PWM = 49;
constexpr uint32_t BACK_BRAKE_MS = 60, BACK_MAX_MS = 600, RECOVERY_MAX_MS = 2600;
constexpr float RED_PROBE_CM = 5.5f;  // jendela empiris termasuk waktu voting merah/pink
constexpr float RED_BACK_MIN_CM = 4.5f; // abaikan tepi lingkaran saat mundur
constexpr float RED_ARC_MAX_CM = 12.0f; // rata-rata perjalanan roda, validasi di arena
constexpr float ADV_CM=2.0f; // maju 2 cm sebelum pivot di simpang (diukur untuk EduRover V4)
constexpr float D_TARGET_CM=0, D_JEPIT_CM=0; // ukur setelah berhenti di zona objek
constexpr bool BACK_SAFE=true; // arena kosong, nonaktifkan jika jalur belakang terhalang
constexpr bool WIDE_CENTER=true;  // 0011100, 0001110, 0111000 dianggap TRACK (garis 20 mm / pitch 12 mm)
#define EDU_OUTER_UPPER_ROUTE 1 // 1 = jalur luar 73 cm pasca angka 8 | 0 = jalur dalam 25.2 cm + gigi 19 cm
constexpr bool OUTER_UPPER_ROUTE=(EDU_OUTER_UPPER_ROUTE != 0);
constexpr int TRIM_L=0,TRIM_R=0;
constexpr uint32_t START_DELAY_MS=1500;
constexpr float COUNTS_PER_CM = 42.09f; // pulsa encoder per cm (2 tepi per siklus)
// Gripper dua servo MG90S yang dipasang BERHADAPAN (cagak mirror).
// Saat membuka, servo 1 di OPEN1 dan servo 2 di OPEN2.
// Saat menutup, servo 1 turun ke CLOSED1 dan servo 2 naik ke CLOSED2.
constexpr int   SERVO_OPEN1    = 90;    // derajat, servo 1 (GPIO7) saat buka
constexpr int   SERVO_CLOSED1  = 41;    // derajat, servo 1 (GPIO7) saat menutup
constexpr int   SERVO_OPEN2    = 41;    // derajat, servo 2 (GPIO8) saat buka
constexpr int   SERVO_CLOSED2  = 90;    // derajat, servo 2 (GPIO8) saat menutup
constexpr unsigned long SERVO_WAIT_MS = 700; // ms, waktu tunggu servo bergerak
// BATAS PARAMETER REST API
// Nilai di-clamp agar dashboard tidak bisa memasukkan angka berbahaya.
// ---------------------------------------------------------------------
constexpr int   API_BASE_SPEED_MIN = 60;   // PWM
constexpr int   API_BASE_SPEED_MAX = 230;  // PWM
constexpr float API_ADV_MIN        = 0.5f; // cm
constexpr float API_ADV_MAX        = 14.0f; // cm
constexpr float API_SLOW_MIN       = 0.3f; // faktor kecepatan
constexpr float API_SLOW_MAX       = 1.0f; // faktor kecepatan
constexpr int   API_TTL_MIN        = 50;   // ms
constexpr int   API_TTL_MAX        = 2000; // ms
constexpr int   API_TTL_DEFAULT    = 300;  // ms
constexpr int   API_DRIVE_MAX      = 255;  // PWM, batas perintah manual REST

// ---------------------------------------------------------------------
// KONTROL MANUAL (mode 9)
// ---------------------------------------------------------------------
constexpr unsigned long MANUAL_TIMEOUT_MS = 300; // ms, perintah manual kedaluwarsa
constexpr float MAN_INNER = 0.35f; // faktor kecepatan roda dalam saat menikung
constexpr float MAN_PIVOT = 0.70f; // faktor kecepatan saat berputar di tempat
constexpr uint8_t MAN_KEY_MASK = 0x0F; // bit tombol: 1 maju, 2 mundur, 4 kiri, 8 kanan
constexpr int MAN_SPD_MIN_CLAMP = 30;  // PWM, batas bawah dari URL
constexpr int MAN_SPD_MAX_CLAMP = 255; // PWM, batas atas dari URL
constexpr int MAN_SPD_DEFAULT   = 150; // PWM, kecepatan awal
constexpr int MAN_SLIDER_MIN    = 40;  // PWM, batas bawah slider dashboard

