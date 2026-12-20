#pragma once

#include "junction.h"

// [MISI-00] Antarmuka antara mesin keadaan, tombol dan API.
void missionStart();
void missionStop();
void missionService();
void missionResetState();
void manualStep();
void testLoop();
void apiSetup();
String statusJson();
String configJson();

