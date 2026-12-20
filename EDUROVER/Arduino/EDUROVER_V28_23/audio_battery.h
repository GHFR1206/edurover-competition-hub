#pragma once
// =====================================================================
// AUDIO DAN BATERAI
// Sintesis nada I2S untuk speaker MAX98357A dan pemantauan tegangan
// baterai pada task FreeRTOS terpisah (core 0).
// =====================================================================

#include <Arduino.h>
#include "config.h"

#include "shared_state.h"


/** Panjang array nada (jumlah pasangan frekuensi-durasi). */
#define SEQ_LEN(a) ((uint8_t)(sizeof(a) / sizeof(a[0])))

// ---------------------------------------------------------------------
// NADA
// Setiap nada disimpan sebagai pasangan {frekuensi Hz, durasi ms}.
// Frekuensi 0 berarti jeda hening.
// ---------------------------------------------------------------------
enum SoundId : uint8_t {
  SND_START, SND_PICK, SND_PLACE, SND_FINISH, SND_CP, SND_BONUS,
  SND_PENALTY, SND_LOWBATT, SND_ERROR, SND_POWER_ON, SND_POWER_OFF, SND_CP2, SND_HORN, SND_COUNT
};

// Tabel nada didefinisikan di file utama.
extern const uint16_t SEQ_START[];
extern const uint16_t SEQ_PICK[];
extern const uint16_t SEQ_PLACE[];
extern const uint16_t SEQ_FINISH[];
extern const uint16_t SEQ_CP[];
extern const uint16_t SEQ_CP2[];
extern const uint16_t SEQ_BONUS[];
extern const uint16_t SEQ_PENALTY[];
extern const uint16_t SEQ_LOWBATT[];
extern const uint16_t SEQ_ERROR[];
extern const uint16_t SEQ_POWER_ON[];
extern const uint16_t SEQ_POWER_OFF[];

// Jumlah entri tiap tabel (didefinisikan di file utama setelah tabelnya).
extern const uint8_t SEQ_LEN_START;
extern const uint8_t SEQ_LEN_PICK;
extern const uint8_t SEQ_LEN_PLACE;
extern const uint8_t SEQ_LEN_FINISH;
extern const uint8_t SEQ_LEN_CP;
extern const uint8_t SEQ_LEN_CP2;
extern const uint8_t SEQ_LEN_BONUS;
extern const uint8_t SEQ_LEN_PENALTY;
extern const uint8_t SEQ_LEN_LOWBATT;
extern const uint8_t SEQ_LEN_ERROR;
extern const uint8_t SEQ_LEN_POWER_ON;
extern const uint8_t SEQ_LEN_POWER_OFF;

/**
 * Sintesis nada sederhana (gelombang sinus + fade in/out) ke I2S.
 *
 * Task audio berjalan di core 0 dan mengisi DMA dengan keheningan saat
 * antrean kosong, sehingga amplifier tetap mendapat clock dan tidak
 * menimbulkan klik saat nada berikutnya diputar.
 */
class EduAudio {
public:
  /** Siapkan kanal I2S dan task pemutar nada. */
  // [AUDIO-02] Siapkan kanal audio dan antrean nada.
  bool begin() {
    if (_ok) return true;
    if (!_i2sInit()) return false;
    _q = xQueueCreate(8, sizeof(uint8_t));
    if (!_q) return false;
    _ok = (xTaskCreatePinnedToCore(_entry, "edu_audio", 4096, this, 2, NULL, 0) == pdPASS);
    return _ok;
  }

  /**
   * Antrekan satu nada untuk diputar.
   *
   * @param id  SoundId
   * @note  Tidak blocking; nada dibuang bila antrean penuh atau audio gagal
   *        diinisialisasi.
   */
  // [AUDIO-03] Prioritaskan nada FINISH.
  void play(uint8_t id) {
    if (!_ok || id >= SND_COUNT) return;
    if (id == SND_FINISH) {
      xQueueReset(_q); // prioritaskan finish, nada aktif tetap selesai
      xQueueSendToFront(_q, &id, 0);
    } else xQueueSend(_q, &id, 0);
  }

private:
  enum { CHUNK = 128 }; // frame per potong DMA

  // [AUDIO-04] Mulai task pemutar suara.
  static void _entry(void* p) { ((EduAudio*)p)->_run(); }

  // [AUDIO-05] Isi buffer audio meskipun tidak ada nada.
  void _run() {
    for (;;) {
      uint8_t id;
      if (xQueueReceive(_q, &id, 0) == pdTRUE) _playId(id);
      else {
        memset(_buf, 0, sizeof(_buf));
        _write(CHUNK);
      }
    }
  }

  // [AUDIO-06] Pilih urutan nada berdasarkan event.
  void _playId(uint8_t id) {
    const uint16_t* s = NULL;
    uint8_t n = 0;
    switch (id) {
      case SND_HORN: _tone(740, 140); return;
      case SND_START:     s = SEQ_START;     n = SEQ_LEN_START;     break;
      case SND_PICK:      s = SEQ_PICK;      n = SEQ_LEN_PICK;      break;
      case SND_PLACE:     s = SEQ_PLACE;     n = SEQ_LEN_PLACE;     break;
      case SND_FINISH:    s = SEQ_FINISH;    n = SEQ_LEN_FINISH;    break;
      case SND_CP2:       s = SEQ_CP2;       n = SEQ_LEN_CP2;       break;
      case SND_CP:        s = SEQ_CP;        n = SEQ_LEN_CP;        break;
      case SND_BONUS:     s = SEQ_BONUS;     n = SEQ_LEN_BONUS;     break;
      case SND_PENALTY:   s = SEQ_PENALTY;   n = SEQ_LEN_PENALTY;   break;
      case SND_LOWBATT:   s = SEQ_LOWBATT;   n = SEQ_LEN_LOWBATT;   break;
      case SND_ERROR:     s = SEQ_ERROR;     n = SEQ_LEN_ERROR;     break;
      case SND_POWER_ON:  s = SEQ_POWER_ON;  n = SEQ_LEN_POWER_ON;  break;
      case SND_POWER_OFF: s = SEQ_POWER_OFF; n = SEQ_LEN_POWER_OFF; break;
    }
    // Array nada berisi pasangan (frekuensi, durasi), jadi melangkah 2.
    for (uint8_t i = 0; i + 1 < n; i += 2) _tone(s[i], s[i + 1]);
  }

  /**
   * Mainkan satu nada sinus.
   *
   * @param f   frekuensi (Hz); 0 = hening
   * @param ms  durasi (ms)
   */
  // [AUDIO-07] Bentuk gelombang untuk satu frekuensi dan durasi.
  void _tone(uint16_t f, uint16_t ms) {
    const float amp = 32767.0f * (EDU_VOLUME > 100 ? 100 : EDU_VOLUME) / 100.0f;
    const float step = 2.0f * PI * f / (float)EDU_AUDIO_RATE;
    uint32_t total = (uint32_t)EDU_AUDIO_RATE * ms / 1000;
    uint32_t fade = EDU_AUDIO_RATE / 200; // ramp 5 ms untuk mencegah klik
    if (fade * 2 > total) fade = total / 2;
    uint32_t done = 0;
    while (done < total) {
      uint32_t m = total - done;
      if (m > (uint32_t)CHUNK) m = CHUNK;
      for (uint32_t i = 0; i < m; i++) {
        uint32_t k = done + i;
        float a = 0.0f;
        if (f > 0) {
          a = sinf(_phase) * amp;
          _phase += step;
          if (_phase > 2.0f * PI) _phase -= 2.0f * PI;
          if (fade > 0) {
            if (k < fade) a *= (float)k / fade;
            else if (total - k <= fade) a *= (float)(total - k) / fade;
          }
        }
        int16_t v = (int16_t)a;
        _buf[2 * i] = v;
        _buf[2 * i + 1] = v;
      }
      _write(m);
      done += m;
    }
  }

  /** Kirim sejumlah frame stereo 16-bit ke I2S (blocking). */
  // [AUDIO-08] Kirim frame stereo ke I2S.
  void _write(uint32_t frames) {
    size_t w = 0;
#if EDU_CORE3
    i2s_channel_write(_tx, _buf, frames * 4, &w, portMAX_DELAY);
#else
    i2s_write(I2S_NUM_0, _buf, frames * 4, &w, portMAX_DELAY);
#endif
  }

  /** Inisialisasi kanal I2S TX standar (Philips, stereo 16-bit). */
  // [AUDIO-09] Konfigurasikan clock dan pin amplifier.
  bool _i2sInit() {
#if EDU_CORE3
    i2s_chan_config_t cc = I2S_CHANNEL_DEFAULT_CONFIG(I2S_NUM_AUTO, I2S_ROLE_MASTER);
    if (i2s_new_channel(&cc, &_tx, NULL) != ESP_OK) return false;
    i2s_std_clk_config_t clk = EDU_I2S_CLK(EDU_AUDIO_RATE);
    i2s_std_slot_config_t slot = EDU_I2S_SLOT(I2S_DATA_BIT_WIDTH_16BIT, I2S_SLOT_MODE_STEREO);
    i2s_std_config_t sc = {};
    sc.clk_cfg = clk;
    sc.slot_cfg = slot;
    sc.gpio_cfg.mclk = I2S_GPIO_UNUSED;
    sc.gpio_cfg.bclk = (gpio_num_t)EDU_I2S_BCLK;
    sc.gpio_cfg.ws = (gpio_num_t)EDU_I2S_LRC;
    sc.gpio_cfg.dout = (gpio_num_t)EDU_I2S_DIN;
    sc.gpio_cfg.din = I2S_GPIO_UNUSED;
    if (i2s_channel_init_std_mode(_tx, &sc) != ESP_OK) return false;
    return i2s_channel_enable(_tx) == ESP_OK;
#else
    i2s_config_t cfg = {};
    cfg.mode = (i2s_mode_t)(I2S_MODE_MASTER | I2S_MODE_TX);
    cfg.sample_rate = EDU_AUDIO_RATE;
    cfg.bits_per_sample = I2S_BITS_PER_SAMPLE_16BIT;
    cfg.channel_format = I2S_CHANNEL_FMT_RIGHT_LEFT;
    cfg.communication_format = I2S_COMM_FORMAT_STAND_I2S;
    cfg.intr_alloc_flags = ESP_INTR_FLAG_LEVEL1;
    cfg.dma_buf_count = 4;
    cfg.dma_buf_len = 256;
    cfg.tx_desc_auto_clear = true;
    if (i2s_driver_install(I2S_NUM_0, &cfg, 0, NULL) != ESP_OK) return false;
    i2s_pin_config_t pins = {};
    pins.mck_io_num = I2S_PIN_NO_CHANGE;
    pins.bck_io_num = EDU_I2S_BCLK;
    pins.ws_io_num = EDU_I2S_LRC;
    pins.data_out_num = EDU_I2S_DIN;
    pins.data_in_num = I2S_PIN_NO_CHANGE;
    return i2s_set_pin(I2S_NUM_0, &pins) == ESP_OK;
#endif
  }

  bool _ok = false;
  QueueHandle_t _q = NULL;
#if EDU_CORE3
  i2s_chan_handle_t _tx = NULL;
#endif
  float _phase = 0.0f;
  int16_t _buf[2 * CHUNK];
};

extern EduAudio audio;

/** Pintasan antre nada. */
void playSound(uint8_t id);

/**
 * Pemantau tegangan baterai dan pengendali LED indikator.
 *
 * Pembacaan memakai rata-rata EDU_BATT_ADC_SAMPLES sampel ADC lalu
 * difilter low-pass. Status memakai histeresis agar tidak berkedip di
 * sekitar ambang. Task berjalan di core 0.
 */
class EduBattery {
public:
  enum State : uint8_t { NO_BATT = 0, CRIT = 1, WARN = 2, OK = 3 };

  /** Siapkan pin LED, ADC, dan task pemantau. */
  // [BAT-01] Mulai pemantauan baterai melalui ADC.
  bool begin() {
    if (_started) return true;
    pinMode(EDU_BATT_LED_PIN, OUTPUT);
    digitalWrite(EDU_BATT_LED_PIN, !EDU_BATT_LED_ACTIVE);
    analogReadResolution(12);
    analogSetPinAttenuation(EDU_VBAT_ADC_PIN, ADC_11db);
    _v = _read();
    _state = _fresh(_v);
    _alarmState = OK;
    _started = (xTaskCreatePinnedToCore(_entry, "edu_batt", EDU_BATT_STACK, this, EDU_BATT_PRIO, NULL, 0) == pdPASS);
    return _started;
  }

  /** Tegangan baterai terfilter (volt). */
  // [BAT-02] Ambil tegangan terfilter.
  float volts() { return _v; }

  /** Tegangan pin ADC terakhir (millivolt). */
  // [BAT-03] Baca tegangan pin dalam milivolt.
  uint32_t pinMv() { return _mv; }

  /** Status baterai saat ini. */
  // [BAT-04] Ambil status baterai.
  State state() { return _state; }

  /** Nama status untuk JSON dan dashboard. */
  // [BAT-05] Sediakan label untuk dashboard.
  const char* stateName() {
    switch (_state) {
      case OK:   return "OK";
      case WARN: return "LEMAH";
      case CRIT: return "KRITIS";
      default:   return "tanpa baterai";
    }
  }

private:
  // [BAT-06] Mulai task pemantauan.
  static void _entry(void* p) { ((EduBattery*)p)->_run(); }

  /**
   * Baca tegangan baterai dari rata-rata sampel ADC.
   *
   * @return tegangan baterai (volt) setelah dikoreksi pembagi dan kalibrasi
   */
  // [BAT-07] Hitung tegangan baterai dari pembagi tegangan.
  float _read() {
    uint32_t sum = 0;
    for (int i = 0; i < EDU_BATT_ADC_SAMPLES; i++) sum += analogReadMilliVolts(EDU_VBAT_ADC_PIN);
    _mv = sum / EDU_BATT_ADC_SAMPLES;
    return (_mv / 1000.0f) * ((EDU_VBAT_RTOP + EDU_VBAT_RBOT) / EDU_VBAT_RBOT) * EDU_VBAT_CAL;
  }

  /** Petakan tegangan ke status tanpa histeresis. */
  // [BAT-08] Tentukan status awal dari tegangan.
  State _fresh(float v) {
    if (v < EDU_VBAT_PRESENT) return NO_BATT;
    if (v < EDU_VBAT_CRIT) return CRIT;
    if (v < EDU_VBAT_WARN) return WARN;
    return OK;
  }

  /**
   * Perbarui status dengan histeresis.
   *
   * Status hanya boleh naik bila tegangan sudah melewati ambang dikurangi
   * EDU_VBAT_HYST, sehingga LED dan alarm tidak berosilasi saat beban
   * berubah.
   */
  // [BAT-09] Perbarui ambang peringatan baterai.
  void _updateState() {
    State n = _fresh(_v);
    if (n < _state) _state = n;
    else if (n > _state && _fresh(_v - EDU_VBAT_HYST) > _state) _state = _fresh(_v - EDU_VBAT_HYST);
  }

  // [BAT-10] Baca baterai dan atur indikator secara berkala.
  void _run() {
    uint32_t lastSample = millis();
    for (;;) {
      uint32_t now = millis();
      if (now - lastSample >= EDU_BATT_SAMPLE_MS) {
        lastSample = now;
        float raw = _read();
        _v += EDU_BATT_FILTER * (raw - _v);
        _updateState();
#if EDU_BATT_ALARM
        // Saat status berubah, paksa alarm berikutnya bisa langsung berbunyi.
        if (_state != _alarmState) {
          _alarmState = _state;
          _lastAlarm = now - EDU_ALARM_FORCE_MS;
        }
        if ((_state == WARN || _state == CRIT) &&
            now - _lastAlarm >= (_state == CRIT ? EDU_ALARM_CRIT_MS : EDU_ALARM_WARN_MS)) {
          _lastAlarm = now;
          audio.play(SND_LOWBATT);
        }
#endif
      }
      // Pola LED: nyala tetap (OK), kedip 1 Hz (lemah), kedip 5 Hz (kritis),
      // pulsa pendek tiap 1,5 s (baterai tidak terpasang).
      bool on = (_state == OK) ||
                (_state == WARN && ((now / EDU_LED_WARN_HALF_MS) % 2) == 0) ||
                (_state == CRIT && ((now / EDU_LED_CRIT_HALF_MS) % 2) == 0) ||
                (_state == NO_BATT && EDU_BATT_LED_NOBATT &&
                 (now % EDU_LED_NOBATT_PERIOD_MS) < EDU_LED_NOBATT_PULSE_MS);
      digitalWrite(EDU_BATT_LED_PIN, on ? EDU_BATT_LED_ACTIVE : !EDU_BATT_LED_ACTIVE);
      vTaskDelay(pdMS_TO_TICKS(EDU_BATT_TICK_MS));
    }
  }

  bool _started = false;
  volatile float _v = 0.0f;      // tegangan terfilter (volt)
  volatile uint32_t _mv = 0;     // tegangan pin ADC (millivolt)
  volatile State _state = NO_BATT;
  State _alarmState = OK;
  uint32_t _lastAlarm = 0;
};

extern EduBattery battery;

