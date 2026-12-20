#pragma once
// =====================================================================
// JARINGAN DAN WEB
// Task jaringan (core 0): WiFi STA dengan fallback AP, mDNS, OTA,
// server HTTP, dashboard, dan pengiriman event ke server luar.
//
// Thread-safety: task ini hanya menulis variabel volatile yang sudah
// disepakati (g_msState, g_msReq, g_man*, g_estop, g_api*) dan tidak
// pernah menyentuh sensor atau motor secara langsung. Perubahan state
// misi dilakukan loop utama lewat missionService().
// =====================================================================

#include <Arduino.h>
#include <WiFi.h>
#include <WebServer.h>
#include <Update.h>
#include <ESPmDNS.h>
#include <ArduinoOTA.h>
#include <Preferences.h>
#include <HTTPClient.h>
#include "config.h"

#include "shared_state.h"

#include "netlog.h"


/** Autentikasi HTTP basic untuk halaman web. */
bool webAuth();

/** Daftarkan route web (dashboard, manual, OTA) lalu mulai server HTTP. */
void netWebSetup();

/**
 * Kirim event misi yang belum terkirim ke EDU_REPORT_URL.
 *
 * @note  Non-blocking kecuali sedang ada HTTP POST berjalan. Bila URL
 *        kosong atau WiFi terputus, fungsi langsung kembali.
 */
void netReportPump();

/** Badan task jaringan (tidak pernah kembali). */
void netTask(void* arg);

/** Buat task jaringan yang dipin ke core 0. */
void netBegin();

/** Baca perintah dari serial dan tombol BOOT (dipanggil dari task jaringan). */
void inputPoll();

/** Proses satu karakter perintah serial. */
void inputCmd(char c);

