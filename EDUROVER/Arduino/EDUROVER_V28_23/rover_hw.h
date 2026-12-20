#pragma once
// =====================================================================
// ROVER HW
// Abstraksi perangkat keras EDUROVER V4: MCP23017 (sensor garis + arah
// motor + LED), driver motor dengan PID kecepatan, TCS34725, encoder,
// dan servo gripper.
// =====================================================================

#include <Arduino.h>
#include <Wire.h>
#include <freertos/FreeRTOS.h>
#include <freertos/task.h>
#include <freertos/queue.h>
#include <Adafruit_MCP23X17.h>

#include <Adafruit_TCS34725.h>

#include "config.h"

#include "shared_state.h"

#include "tcs_poll.h"


// ---------------------------------------------------------------------
// PETA SENSOR GARIS
// Indeks 0..6 = IR1..IR7, center = indeks 3.
//
//   indeks :  0     1     2     3     4     5     6
//   sensor : IR1   IR2   IR3   IR4   IR5   IR6   IR7
//   posisi : <---- sayap kiri ----|---- sayap kanan ---->
//                              center
//
// Error kemudi e dihitung dari titik tengah cluster:
//   e = -3 (paling kiri / IR1) .. 0 (center / IR4) .. +3 (paling kanan / IR7)
// Nilai negatif berarti garis di kiri robot, sehingga robot harus
// mengurangi kecepatan roda kiri dan menambah roda kanan.
// ---------------------------------------------------------------------

/** Konfigurasi satu motor: PWM GPIO dan bit arah pada MCP23017. */
struct MotorCfg {
  uint8_t pwm;   // GPIO untuk PWM
  uint8_t in1;   // bit MCP23017 GPIOA untuk arah 1
  uint8_t in2;   // bit MCP23017 GPIOA untuk arah 2
  uint8_t encA;  // GPIO encoder kanal A
  uint8_t encB;  // GPIO encoder kanal B
};

extern const MotorCfg MOT[2];
extern const bool MOT_INV[2];
extern volatile long g_cnt[2]; // pulsa encoder sejak boot

// ISR encoder (definisi di file utama). Tanpa IRAM_ATTR pada deklarasi agar
// atribut section tidak bertabrakan dengan definisi.
void isrEnc0();
void isrEnc1();

// Pemetaan indeks motor ke sisi robot.
#define IDX_L (EDU_SWAP_SIDES ? 1 : 0)
#define IDX_R (EDU_SWAP_SIDES ? 0 : 1)




/**
 * Driver perangkat keras EDUROVER V4.
 *
 * Satu objek global (`edurover`) dipakai loop utama. Semua method
 * non-blocking kecuali yang jelas diberi catatan blocking (gripper,
 * autoLinePolarity).
 */
class EduRoverV4 {
public:
  EduRoverV4() : _tcs(EDU_TCS_INTEG, EDU_TCS_GAIN) {}

  // --- Inisialisasi perangkat -----------------------------------------

  /**
   * Inisialisasi MCP23017: GPIOA sebagai keluaran (LED + arah motor),
   * GPIOB sebagai masukan (7 sensor garis).
   *
   * @return true bila MCP23017 merespons di bus I2C
   * @note  GPIOB bit 1..7 diberi pull-up internal bila EDU_LINE_PULLUP.
   */
  // [HW-01] Konfigurasikan pin ekspander MCP23017.
  bool beginMcp() {
    if (_mcpOk) return true;
    _wireBegin();
    if (!_mcp.begin_I2C(EDU_MCP_ADDR, &Wire)) return false;
    for (uint8_t p = 0; p < 6; p++) _mcp.pinMode(p, OUTPUT);
    for (uint8_t p = 6; p < 16; p++) _mcp.pinMode(p, INPUT);
#if EDU_LINE_PULLUP
    for (uint8_t p = 9; p < 16; p++) _mcp.pinMode(p, INPUT_PULLUP);
#endif
    // LED dimatikan saat start sesuai polaritas aktifnya.
    _mcpOut = EDU_MCP_LED_ACTIVE_HIGH ? 0 : (uint8_t)EDU_MCP_LED_MASK;
    _mcpSent = _mcpOut;
    _mcp.writeGPIOA(_mcpOut);
    Wire.setClock(EDU_I2C_HZ);
    _mcpOk = true;
    return true;
  }

  /** Alias beginMcp; sensor garis berada di MCP23017 yang sama. */
  // [HW-02] Hubungkan sensor garis ke ekspander.
  bool beginLineSensors() { return beginMcp(); }

  /**
   * Pasang interupsi CHANGE pada kedua kanal tiap encoder.
   *
   * @return selalu true (tidak ada jalur gagal yang dilaporkan)
   * @note  Kedua kanal memakai ISR yang sama sehingga setiap tepi
   *        menambah satu pulsa; hitungan 2x lebih rapat dari quadrature
   *        penuh, dan itu sudah diperhitungkan di COUNTS_PER_CM.
   */
  // [HW-03] Aktifkan interupsi pada kedua kanal encoder.
  bool beginEncoders() {
    if (_encOk) return true;
    for (int m = 0; m < 2; m++) {
#if EDU_ENC_PULLUP
      pinMode(MOT[m].encA, INPUT_PULLUP);
      pinMode(MOT[m].encB, INPUT_PULLUP);
#else
      pinMode(MOT[m].encA, INPUT);
      pinMode(MOT[m].encB, INPUT);
#endif
    }
    attachInterrupt(digitalPinToInterrupt(MOT[0].encA), isrEnc0, CHANGE);
    attachInterrupt(digitalPinToInterrupt(MOT[0].encB), isrEnc0, CHANGE);
    attachInterrupt(digitalPinToInterrupt(MOT[1].encA), isrEnc1, CHANGE);
    attachInterrupt(digitalPinToInterrupt(MOT[1].encB), isrEnc1, CHANGE);
    _encOk = true;
    resetDistance();
    return true;
  }

  /**
   * Siapkan PWM motor dan lepaskan STBY.
   *
   * @return true bila MCP23017 juga siap
   * @note  STBY di-set HIGH di sini; powerOff() yang menurunkannya kembali.
   */
  // [HW-04] Siapkan PWM, aktifkan driver dan rem roda.
  bool beginMotors() {
    if (_motorsOk) return true;
    if (!beginMcp()) return false;
#if EDU_CORE3
    if (!ledcAttach(EDU_A_PWM, EDU_MOTOR_PWM_HZ, EDU_MOTOR_PWM_BITS)) return false;
    if (!ledcAttach(EDU_B_PWM, EDU_MOTOR_PWM_HZ, EDU_MOTOR_PWM_BITS)) return false;
#else
    ledcSetup(0, EDU_MOTOR_PWM_HZ, EDU_MOTOR_PWM_BITS);
    ledcAttachPin(EDU_A_PWM, 0);
    ledcSetup(1, EDU_MOTOR_PWM_HZ, EDU_MOTOR_PWM_BITS);
    ledcAttachPin(EDU_B_PWM, 1);
#endif
    pinMode(EDU_STBY, OUTPUT);
    digitalWrite(EDU_STBY, HIGH);
    _motorsOk = true;
    _lastUpdMs = millis();
    for (int m = 0; m < 2; m++) {
      _lastCnt[m] = g_cnt[m];
      _meas[m] = 0;
      _integ[m] = 0;
      _cmd[m] = 0;
    }
    stopMotors();
    return true;
  }

  /** Inisialisasi sensor warna TCS34725. */
  // [HW-05] Periksa koneksi TCS34725.
  bool beginColor() {
    if (_colorOk) return true;
    _wireBegin();
    _colorOk = _tcs.begin(EDU_TCS_ADDR, &Wire);
    _tcsUs = micros();
    return _colorOk;
  }

  // Sesudah setup hanya tugas ini yang memiliki Wire. Queue satu elemen
  // menyimpan pembacaan dan perintah terbaru tanpa menunggu ruang kosong.
  bool startBus() {
    if (_busTask) return true;
    if (!_mcpOk || !Wire.setClock(EDU_I2C_HZ)) return false;
    Wire.setTimeOut(EDU_BUS_TIMEOUT_MS);
    _lineQueue = xQueueCreate(1, sizeof(LineSample));
    _colorQueue = xQueueCreate(1, sizeof(ColorSample));
    _outputQueue = xQueueCreate(1, sizeof(Output));
    if (!_lineQueue || !_colorQueue || !_outputQueue) return false;
    return xTaskCreatePinnedToCore([](void *arg) {
      static_cast<EduRoverV4 *>(arg)->_busLoop();
    }, "edu_i2c", 4096, this, 2, &_busTask, 1) == pdPASS;
  }

  /** Siapkan PWM kedua servo dan langsung gerakkan ke posisi buka. */
  // [HW-06] Pasang PWM kedua servo dan buka penjepit.
  bool beginGripper() {
    if (_gripOk) return true;
#if EDU_CORE3
    if (!ledcAttach(EDU_SERVO_PIN, EDU_SERVO_HZ, EDU_SERVO_PWM_BITS)) return false;
    if (!ledcAttach(EDU_SERVO2_PIN, EDU_SERVO_HZ, EDU_SERVO_PWM_BITS)) return false;
#else
    ledcSetup(2, EDU_SERVO_HZ, EDU_SERVO_PWM_BITS);
    ledcAttachPin(EDU_SERVO_PIN, 2);
    ledcSetup(3, EDU_SERVO_HZ, EDU_SERVO_PWM_BITS);
    ledcAttachPin(EDU_SERVO2_PIN, 3);
#endif
    _gripOk = true;
    _servoDeg2(_gOpen1, _gOpen2);
    return true;
  }

  // --- Kendali motor --------------------------------------------------

  /**
   * Set perintah kecepatan roda. Nilai di-clamp ke -255..255.
   *
   * @param left   PWM roda kiri (negatif = mundur)
   * @param right  PWM roda kanan (negatif = mundur)
   * @note  Bila kedua nilai nol, integral direset dan driver langsung
   *        di-rem (IN1 dan IN2 keduanya HIGH = brake).
   */
  // [HW-07] Tentukan kecepatan manual atau rem kedua motor.
  void drive(int left, int right) {
    if (!_motorsOk) return;
    _cmd[IDX_L] = (float)constrain(left, -255, 255);
    _cmd[IDX_R] = (float)constrain(right, -255, 255);
    if (left == 0 && right == 0) {
      for (int m = 0; m < 2; m++) {
        _integ[m] = 0;
        _setOutput(m, 0, 0);
      }
      _flush();
    }
  }

  // [MOTOR-01] Terapkan PWM Sugeno langsung, tanpa PI kedua dari mode manual.
  void drivePWM(int l,int r){
    if(!_motorsOk)return;
    if(g_estop||g_otaBusy||(!l&&!r)){stopMotors();return;}
    _setOutput(IDX_L,(l>0)-(l<0),abs(l));
    _setOutput(IDX_R,(r>0)-(r<0),abs(r));
    _flush();
  }

  // [IR-00] Urutkan port fisik menjadi tujuh bit, tanpa memakai data lama saat I2C gagal.
  bool rawBits(uint8_t& bits){
    uint8_t port;
    LineSample sample;
    if (!_busTask || xQueuePeek(_lineQueue, &sample, 0) != pdTRUE ||
        !sample.valid || uint32_t(micros() - sample.us) > EDU_IR_MAX_AGE_US)
      return false;
    port = sample.bits;
    static const uint8_t mapIR[7]=EDU_LINE_MAP;
    bits=0;
    for(int i=0;i<7;i++) bits=(bits<<1)|((port>>mapIR[EDU_LINE_REVERSED?6-i:i])&1);
    return true;
  }

  /** Hentikan kedua roda (brake). */
  // [HW-08] Rem kedua roda tanpa menunggu siklus berikutnya.
  void stopMotors() { drive(0, 0); }

  /**
   * Update PID kecepatan roda dan tulis keluaran ke driver.
   *
   * Dipanggil berulang dari loop utama; keluar segera bila belum mencapai
   * EDU_SPD_PERIOD_MS. Setiap roda memakai feed-forward + PI pada
   * kecepatan terukur (counts/s), dengan pembatasan keluaran agar tidak
   * melebihi feed-forward + EDU_SPD_CORR_LIMIT.
   *
   * Deteksi encoder mati: bila PWM sudah >= EDU_ENC_DEAD_PWM tetapi
   * kecepatan terukur tetap < EDU_ENC_DEAD_CPS selama EDU_ENC_DEAD_MS,
   * roda beralih ke mode open-loop (feed-forward saja) sampai kecepatan
   * terukur melewati EDU_ENC_REVIVE_CPS.
   *
   * @note  Langsung menghentikan motor bila OTA berjalan atau e-stop aktif.
   *        Tidak blocking.
   */
  // [HW-09] Kendalikan kecepatan roda dalam mode manual.
  void update() {
    if (!_motorsOk) return;
    if (g_otaBusy || g_estop) { drive(0, 0); return; }
    unsigned long now = millis();
    unsigned long el = now - _lastUpdMs;
    if (el < EDU_SPD_PERIOD_MS) return;
    _lastUpdMs = now;
    float dt = el / 1000.0f;
    float dtI = dt > EDU_SPD_DT_MAX_S ? EDU_SPD_DT_MAX_S : dt;
    for (int m = 0; m < 2; m++) {
      long c = g_cnt[m];
      long d = c - _lastCnt[m];
      _lastCnt[m] = c;
      float raw = d / dt;
      _meas[m] += EDU_SPD_FILTER * (raw - _meas[m]);

      float cmd = _cmd[m];
      float tn = fabsf(cmd) / 255.0f;
      if (tn < EDU_SPD_CMD_EPS) {
        _integ[m] = 0;
        _setOutput(m, 0, 0);
        continue;
      }

      float ff = EDU_SPD_FF * tn;
      float out;
      if (_encDead[m]) {
        // Open-loop: encoder tidak dipercaya, pakai feed-forward saja.
        out = ff;
        _integ[m] = 0;
        if (_meas[m] > EDU_ENC_REVIVE_CPS) {
          _encDead[m] = false;
          _deadMs[m] = 0;
        }
      } else {
        float mn = _meas[m] / EDU_MAX_CPS;
        float e = tn - mn;
        _integ[m] += EDU_SPD_KI * e * dtI;
        _integ[m] = constrain(_integ[m], -EDU_SPD_I_LIMIT, EDU_SPD_I_LIMIT);
        out = ff + EDU_SPD_KP * e + _integ[m];
        float lim = ff + EDU_SPD_CORR_LIMIT;
        if (lim > 1.0f) lim = 1.0f;
        out = constrain(out, 0.0f, lim);
      }
      int pwm = (int)(EDU_MIN_PWM + out * (255 - EDU_MIN_PWM) + 0.5f);
      if (!_encDead[m]) {
        if (pwm >= EDU_ENC_DEAD_PWM && _meas[m] < EDU_ENC_DEAD_CPS) {
          _deadMs[m] += el;
          if (_deadMs[m] >= EDU_ENC_DEAD_MS) {
            _encDead[m] = true;
            _integ[m] = 0;
          }
        } else {
          _deadMs[m] = 0;
        }
      }
      _setOutput(m, cmd > 0 ? 1 : -1, pwm);
    }
    _flush();
  }

  // --- LED indikator --------------------------------------------------

  /** Nyalakan atau matikan LED indikator di MCP23017. */
  // [HW-10] Perbarui LED tanpa mengubah pin motor.
  void setLeds(bool on) {
    if (!_mcpOk || !EDU_MCP_LED_MASK) return;
    bool high = EDU_MCP_LED_ACTIVE_HIGH ? on : !on;
    if (high) _mcpOut |= (uint8_t)EDU_MCP_LED_MASK;
    else _mcpOut &= (uint8_t)~EDU_MCP_LED_MASK;
    _flush();
  }

  // --- Sensor warna ---------------------------------------------------

  /**
   * Baca satu sampel warna bila sudah melewati jeda polling.
   *
   * @param R  keluaran kanal merah (counts)
   * @param G  keluaran kanal hijau (counts)
   * @param B  keluaran kanal biru (counts)
   * @param C  keluaran kanal clear (counts)
   * @return true bila sampel baru tersedia
   * @note  Mengembalikan false bila belum waktunya polling atau sensor
   *        belum siap; pemanggil tidak perlu menunggu.
   */
  // [HW-11] Ambil sekali hasil polling terbaru dari tugas pemilik bus.
  bool colorPoll(uint16_t& R, uint16_t& G, uint16_t& B, uint16_t& C) {
    ColorSample sample;
    if (!_busTask || !_colorOk || xQueueReceive(_colorQueue, &sample, 0) != pdTRUE ||
        uint32_t(micros() - sample.us) >= EDU_TCS_POLL_US) return false;
    _r = sample.red;
    _g = sample.green;
    _b = sample.blue;
    _c = sample.clear;
    R = _r; G = _g; B = _b; C = _c;
    return true;
  }

  /**
   * Nilai kanal terakhir yang terbaca tanpa memicu pembacaan baru.
   *
   * @param ch  'R', 'G', 'B', atau 'C'
   * @return    nilai kanal, atau 0 bila kode kanal tidak dikenal
   */
  // [HW-12] Baca kanal yang sudah tersimpan tanpa transaksi baru.
  uint16_t colorLast(char ch) {
    switch (ch) {
      case 'R': return _r;
      case 'G': return _g;
      case 'B': return _b;
      case 'C': return _c;
    }
    return 0;
  }

  // --- Odometri -------------------------------------------------------

  /** Set skala odometri (pulsa encoder per cm). */
  // [HW-13] Ubah skala pulsa per sentimeter.
  void setCountsPerCm(float c) { if (c > 0) _countsPerCm = c; }

  /** Pulsa encoder roda kiri sejak resetDistance(). */
  // [HW-14] Hitung pulsa relatif roda kiri.
  long leftCount() { return g_cnt[IDX_L] - _base[IDX_L]; }

  /** Pulsa encoder roda kanan sejak resetDistance(). */
  // [HW-15] Hitung pulsa relatif roda kanan.
  long rightCount() { return g_cnt[IDX_R] - _base[IDX_R]; }

  /** Jadikan posisi encoder saat ini sebagai titik nol odometri. */
  // [HW-16] Tandai posisi awal tanpa menghapus pencacah interupsi.
  void resetDistance() {
    _base[0] = g_cnt[0];
    _base[1] = g_cnt[1];
  }

  /** Jarak tempuh rata-rata kedua roda (cm) sejak resetDistance(). */
  // [HW-17] Ubah pulsa rata-rata menjadi jarak.
  float distanceCm() {
    return (labs(leftCount()) + labs(rightCount())) / 2.0f / _countsPerCm;
  }

  // --- Gripper --------------------------------------------------------

  /**
   * Set sudut buka dan tutup gripper (derajat).
   *
   * Kedua servo adalah CAGAK yang saling berhadapan, jadi gerakannya
   * MIRROR: saat membuka servo 1 di OPEN1 dan servo 2 di OPEN2, saat
   * menutup servo 1 turun ke CLOSED1 dan servo 2 naik ke CLOSED2.
   *
   * Contoh pemasangan sekarang: buka = (90, 0), tutup = (0, 90).
   */
  // [HW-18] Simpan empat sudut buka dan tutup.
  void setGripperAngles(int o1, int c1, int o2, int c2) {
    _gOpen1 = o1; _gClosed1 = c1;
    _gOpen2 = o2; _gClosed2 = c2;
  }

  /** Set waktu tunggu servo mencapai posisi (ms). */
  // [HW-19] Tetapkan durasi tunggu untuk tes manual.
  void setGripperWait(unsigned long ms) { _gWait = ms; }

  /**
   * Gerakkan KEDUA servo ke sudut masing-masing, tanpa blocking.
   *
   * @param deg1  sudut servo 1 (GPIO7)
   * @param deg2  sudut servo 2 (GPIO8)
   * @note  Dipakai TEST_MODE 3 dan oleh gripperOpen/Close.
   */
  // [HW-30] Verifikasi duty kedua pin setelah servo diperintah. Ini tidak mengukur beban.
  bool gripPWMOk(bool closing) {
    uint32_t a = _dutyOf(closing ? _gClosed1 : _gOpen1);
    uint32_t b = _dutyOf(closing ? _gClosed2 : _gOpen2);
#if EDU_CORE3
    return ledcRead(EDU_SERVO_PIN)==a && ledcRead(EDU_SERVO2_PIN)==b;
#else
    return ledcRead(2)==a && ledcRead(3)==b;
#endif
  }

  // [HW-20] Gerakkan dua servo tanpa menahan loop misi.
  void servoPair(int deg1, int deg2) {
    if (!_gripOk) beginGripper();
    _servoDeg2(deg1, deg2);
  }

  /** Gerakkan kedua servo ke sudut yang sama (untuk tes sapu). */
  // [HW-21] Uji satu sudut pada penjepit.
  void servoTest(int deg) {
    if (!_gripOk) beginGripper();
    _servoDeg2(deg, deg);
  }

  /** Buka gripper. Blocking selama _gWait milidetik. */
  // [HW-22] Buka dan tunggu untuk perintah manual.
  void gripperOpen() {
    if (!_gripOk) beginGripper();
    _servoDeg2(_gOpen1, _gOpen2);
    delay(_gWait);
  }

  /** Tutup gripper. Blocking selama _gWait milidetik. */
  // [HW-23] Tutup dan tunggu untuk perintah manual.
  void gripperClose() {
    if (!_gripOk) beginGripper();
    _servoDeg2(_gClosed1, _gClosed2);
    delay(_gWait);
  }

private:
  /** Buka bus I2C sekali saja (SDA/SCL sesuai config). */
  struct LineSample { uint32_t us; uint8_t bits; bool valid; };
  using ColorSample = edu::ColorSample;
  struct Output { uint8_t port; int pwm[2]; };
  QueueHandle_t _lineQueue = nullptr, _colorQueue = nullptr, _outputQueue = nullptr;
  TaskHandle_t _busTask = nullptr;
  Output _requested = {};
  bool _outputOk = true;

  void _pollColorBus() {
    if (!_colorOk) return;
    edu::ColorSample sample;
    if (edu::colorPoll(Wire, micros(), _tcsUs, sample))
      xQueueOverwrite(_colorQueue, &sample);
  }

  void _busLoop() {
    uint32_t lastIR = micros() - 2500;
    for (;;) {
      Output out;
      if (xQueueReceive(_outputQueue, &out, 0) == pdTRUE) _applyOutput(out);
      uint32_t now = micros();
      if (uint32_t(now - lastIR) >= 2500) {
        lastIR = now;
        LineSample sample{now, 0, false};
        sample.valid = _readPortB(sample.bits) && _outputOk;
        if (!sample.valid) ++_i2cErr;
        xQueueOverwrite(_lineQueue, &sample);
      }
      _pollColorBus();
      ulTaskNotifyTake(pdTRUE, 1);
    }
  }

  // [HW-24] Buka bus I2C sekali.
  void _wireBegin() {
    if (_wireOk) return;
    Wire.begin(EDU_SDA_PIN, EDU_SCL_PIN);
    Wire.setClock(EDU_I2C_HZ);
    _wireOk = true;
  }

  /**
   * Baca register GPIOB MCP23017.
   *
   * @param v  keluaran; isi register GPIOB
   * @return   true bila transaksi I2C berhasil
   */
  // [HW-25] Baca bit sensor dari port B.
  bool _readPortB(uint8_t& v) {
    Wire.beginTransmission((uint8_t)EDU_MCP_ADDR);
    Wire.write((uint8_t)EDU_MCP_GPIOB_REG);
    if (Wire.endTransmission(false) != 0) return false;
    if (Wire.requestFrom((uint8_t)EDU_MCP_ADDR, (uint8_t)1) != 1) return false;
    v = (uint8_t)Wire.read();
    return true;
  }

  /**
   * Tulis arah dan PWM satu motor.
   *
   * @param m    indeks motor (0 atau 1)
   * @param dir  1 maju, -1 mundur, 0 rem
   * @param pwm  0..255
   * @note  Arah ditulis sebagai bit pada bayangan GPIOA MCP23017; perubahan
   *        baru dikirim ke chip saat _flush().
   */
  // [HW-26] Pisahkan arah motor dan besaran PWM.
  void _setOutput(int m, int dir, int pwm) {
    if (MOT_INV[m]) dir = -dir;
    uint8_t b1 = (uint8_t)(1 << MOT[m].in1);
    uint8_t b2 = (uint8_t)(1 << MOT[m].in2);
    _mcpOut &= (uint8_t)~(b1 | b2);
    if (dir > 0) _mcpOut |= b1;
    else if (dir < 0) _mcpOut |= b2;
    else _mcpOut |= (uint8_t)(b1 | b2); // brake: kedua pin HIGH
    _requested.pwm[m] = constrain(pwm, 0, 255);
  }

  void _writePWM(int m, int pwm) {
#if EDU_CORE3
    ledcWrite(MOT[m].pwm, pwm);
#else
    ledcWrite(m, pwm);
#endif
  }

  void _applyOutput(const Output &out) {
    if (out.port != _mcpSent || !_outputOk) {
      _writePWM(0, 0);
      _writePWM(1, 0);
      Wire.beginTransmission(uint8_t(EDU_MCP_ADDR));
      Wire.write(uint8_t(EDU_MCP_GPIOA_REG));
      Wire.write(out.port);
      _outputOk = Wire.endTransmission() == 0;
      if (!_outputOk) return;
      _mcpSent = out.port;
    }
    // Perintah baru dapat masuk selama transaksi arah.
    if (_busTask && uxQueueMessagesWaiting(_outputQueue)) return;
    bool inhibit = g_estop || g_otaBusy;
    _writePWM(0, inhibit ? 0 : out.pwm[0]);
    _writePWM(1, inhibit ? 0 : out.pwm[1]);
  }

  void _flush() {
    _requested.port = _mcpOut;
    if (!_busTask) {
      if (_motorsOk) _applyOutput(_requested);
      return;
    }
    xQueueOverwrite(_outputQueue, &_requested);
    if (!_requested.pwm[0] && !_requested.pwm[1]) {
      _writePWM(0, 0);
      _writePWM(1, 0);
    }
    xTaskNotifyGive(_busTask);
  }

  /**
   * Ubah sudut (derajat) menjadi duty PWM servo 50 Hz.
   *
   * @param deg  0..180 derajat; di-clamp
   * @note  Pulsa 500..2400 us dipetakan ke duty 0..16383 pada periode 20 ms.
   */
  /** Hitung duty LEDC untuk satu sudut servo (0..180 derajat). */
  // [HW-28] Konversi sudut servo menjadi duty LEDC.
  static uint32_t _dutyOf(int deg) {
    deg = constrain(deg, 0, EDU_SERVO_DEG_MAX);
    uint32_t us = EDU_SERVO_US_MIN + (uint32_t)deg * EDU_SERVO_US_SPAN / EDU_SERVO_DEG_MAX;
    return (uint32_t)(((uint64_t)us * EDU_SERVO_PWM_MAX) / EDU_SERVO_PERIOD_US);
  }

  /**
   * Tulis dua sudut BERBEDA ke kedua servo.
   *
   * Dua servo dipasang berhadapan (cagak mirror): saat gripper membuka,
   * servo 1 di 90 derajat dan servo 2 di 0 derajat; saat menutup, servo 1
   * turun ke 0 dan servo 2 naik ke 90. Karena itu duty TIDAK boleh
   * dihitung sekali lalu dipakai dua kali seperti versi sebelumnya.
   */
  // [HW-29] Tulis duty tiap servo sesuai orientasi cermin.
  void _servoDeg2(int deg1, int deg2) {
    uint32_t d1 = _dutyOf(deg1);
    uint32_t d2 = _dutyOf(deg2);
#if EDU_CORE3
    ledcWrite(EDU_SERVO_PIN, d1);
    ledcWrite(EDU_SERVO2_PIN, d2);
#else
    ledcWrite(2, d1);
    ledcWrite(3, d2);
#endif
  }

  Adafruit_MCP23X17 _mcp;
  Adafruit_TCS34725 _tcs;
  bool _mcpOk = false, _motorsOk = false, _colorOk = false, _gripOk = false;
  bool _encOk = false, _wireOk = false;
  uint8_t _mcpOut = 0, _mcpSent = 0;
  float _cmd[2] = {0, 0};    // perintah PWM roda (-255..255)
  float _integ[2] = {0, 0};  // akumulator integral PID
  float _meas[2] = {0, 0};   // kecepatan terukur terfilter (counts/s)
  long _lastCnt[2] = {0, 0}; // pulsa encoder pada siklus sebelumnya
  unsigned long _lastUpdMs = 0;
  uint16_t _r = 0, _g = 0, _b = 0, _c = 0; // sampel warna terakhir
  uint32_t _tcsUs = 0;                     // micros() pembacaan warna terakhir
  long _base[2] = {0, 0};                  // pulsa encoder saat reset odometri
  float _countsPerCm = 42.09f;             // pulsa encoder per cm
  // Sudut gripper per servo (derajat). Kedua servo dipasang berhadapan
  // sehingga gerakannya mirror: buka = (90, 41), tutup = (41, 90).
  // Nilai ini hanya default; setup() menimpanya dari config.h.
  int _gOpen1 = 90, _gClosed1 = 41;        // servo 1 (GPIO7)
  int _gOpen2 = 41, _gClosed2 = 90;        // servo 2 (GPIO8)
  unsigned long _gWait = 700;              // waktu tunggu servo (ms)
  unsigned long _i2cErr = 0;     // pencacah galat I2C MCP23017
  bool _encDead[2] = {false, false};
  unsigned long _deadMs[2] = {0, 0}; // akumulasi waktu encoder tidak berputar
};

