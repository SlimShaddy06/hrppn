# CHANGELOG

Semua perubahan penting bagi projek **HRPPN** didokumentasikan dalam fail ini.

## [0.7.0] - Fasa 7: Tuntutan, Kehadiran & Surat — 2026-12-14

### Ditambah
- **Tuntutan (Claims):**
  - Migrasi `claim_types`, `claims`, `claim_items`; model [ClaimType.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Models/ClaimType.php), [Claim.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Models/Claim.php), [ClaimItem.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Models/ClaimItem.php); servis [ClaimService.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Claim/ClaimService.php) dengan kiraan mileage berperingkat, had tahunan, resit di disk `private` ([ClaimReceiptController.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Http/Controllers/ClaimReceiptController.php)), serta kelulusan HR & penyelia (`SupervisorApprovals`).
  - Integrasi bayaran balik tuntutan diluluskan (`pay_with_payroll = true`) terus ke dalam [PayrollRunnerService.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Payroll/PayrollRunnerService.php) sebagai baris `CLAIM` dan ditanda `Paid` apabila payroll dikunci.
  - UI `ClaimTypeResource`, `ClaimResource`, dan `MyClaimResource` (ESS) bersama seeder [ClaimTypeSeeder.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/database/seeders/ClaimTypeSeeder.php).
- **Kehadiran + Geofence & Import Biometrik:**
  - Medan koordinat `latitude`, `longitude`, dan `geofence_radius_meters` pada `branches` ([BranchResource.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Resources/Branches/BranchResource.php)), jadual `attendance_logs`, servis [AttendanceService.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Attendance/AttendanceService.php) (jarak Haversine, semakan lewat/pulang awal, import CSV biometrik), halaman ESS [MyAttendance.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Pages/MyAttendance.php), dan laporan `AttendanceLogResource`.
- **Surat & Templat Dwibahasa:**
  - Jadual `letter_templates` & `generated_letters`, seeder 7 templat rasmi ([LetterTemplateSeeder.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/database/seeders/LetterTemplateSeeder.php)), penjana PDF berkepala surat cawangan ([LetterGeneratorService.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Letter/LetterGeneratorService.php)) yang turut menyimpan salinan dalam fail dokumen staf, serta `LetterTemplateResource` & `GeneratedLetterResource`.
- **Ujian Pest:** Ditambah [PhaseSevenClaimsAttendanceLettersTest.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/tests/Feature/PhaseSevenClaimsAttendanceLettersTest.php).

## [0.6.0] - Fasa 6: Portal Layan Diri Staf (ESS) Penuh — 2026-12-14

### Ditambah
- **Permohonan OT Kendiri Staf & Kemas Kini Keluarga/Waris:**
  - Resource `MyOvertimeResource` (`/admin/{branch}/my-overtimes`) untuk staf memohon kerja lebih masa (OT), melihat anggaran bayaran mengikut kategori hari Terengganu, dan membatalkan permohonan tertunda.
  - [MyProfile.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Pages/MyProfile.php) & [ProfileUpdateRequestService.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Employee/ProfileUpdateRequestService.php) diperluas untuk menyokong pendaftaran **Waris Kecemasan** dan **Anak (pelepasan PCB)** yang disimpan secara tersulit sebelum kelulusan pentadbir HR.
- **Borang TP1 LHDN & Integrasi PCB:**
  - Jadual `tp1_declarations`, model [Tp1Declaration.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Models/Tp1Declaration.php), halaman staf [MyTp1.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Pages/MyTp1.php), dan kelulusan HR [Tp1DeclarationResource.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Resources/Tp1Declarations/Tp1DeclarationResource.php).
  - Pelepasan TP1 yang diluluskan disepadukan terus ke dalam [PcbCalculator.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Payroll/PcbCalculator.php) dan [PayrollRunnerService.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Payroll/PayrollRunnerService.php).
- **Peti Kelulusan Penyelia & Pemangku Pelulus:**
  - Sokongan medan `acting_supervisor_employment_id` pada `employments` dan halaman [SupervisorApprovals.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Pages/SupervisorApprovals.php) supaya penyelia langsung dan pemangku pelulus dapat meluluskan atau menolak cuti dan OT staf bawahan.
  - Kad ESS pada [Dashboard.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Pages/Dashboard.php) dipautkan terus ke Profil Saya, OT Saya, Borang TP1, dan Peti Kelulusan Penyelia.
- **Ujian Pest:** Ditambah [PhaseSixEssTest.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/tests/Feature/PhaseSixEssTest.php).

## [0.5.0] - Fasa 5: Payslip & Laporan Berkanun — 2026-12-14

### Ditambah
- **Slip Gaji PDF Dwibahasa, Pukal & Emel Berpassword:**
  - Pemasangan `barryvdh/laravel-dompdf` dan penciptaan [PayslipPdfService.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Payroll/PayslipPdfService.php) bersama [NumberToWordsHelper.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Support/NumberToWordsHelper.php) untuk jumlah gaji bersih dalam perkataan (BM & EN), ringkasan YTD (kasar, KWSP, PERKESO, SIP, PCB), baki cuti tahunan, serta sokongan saiz **A4** dan **A5**.
  - Muat turun PDF individu, PDF pukal digabung, arkib **ZIP** pukal, serta penghantaran e-mel slip gaji pukal berjadual ([SendPayslipEmailJob.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Jobs/SendPayslipEmailJob.php), [PayslipMail.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Mail/PayslipMail.php)) dengan perlindungan kata laluan PDF (6 digit terakhir No. KP).
  - Portal ESS `MyPayslips` kini membolehkan staf memuat turun **PDF Slip Gaji**, **Borang EA**, dan **Penyata Pengesahan Gaji**.
- **Laporan Berkanun, Senarai Bayaran Gaji & Kemas Kini Profil Staf:**
  - Halaman [StatutoryReports.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Pages/StatutoryReports.php) dan pengeksport: [EpfCarumanExporter.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Statutory/EpfCarumanExporter.php) (KWSP Borang A / e-Caruman CSV), [PerkesoAssistExporter.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Statutory/PerkesoAssistExporter.php) (PERKESO Borang 8A & SIP ASSIST TXT), [LhdnCp39Exporter.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Statutory/LhdnCp39Exporter.php) (CP39, CP8D, CP22, CP22A), [BorangEaService.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Services/Statutory/BorangEaService.php) (Borang EA & Borang E PDF), [PaymentListExport.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Exports/PaymentListExport.php) (Excel & PDF), serta interface kosong [BankExportFormat.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Exports/Bank/BankExportFormat.php).
  - Halaman ESS [MyProfile.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Pages/MyProfile.php) & [ProfileUpdateRequestResource.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Filament/Resources/ProfileUpdateRequests/ProfileUpdateRequestResource.php) untuk permohonan kemas kini no. telefon, alamat, dan akaun bank dengan kelulusan pentadbir & penyulitan PDPA.
- **Ujian Pest:** Ditambah [PhaseFivePayslipAndStatutoryTest.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/tests/Feature/PhaseFivePayslipAndStatutoryTest.php) dan [ProfileUpdateRequestTest.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/tests/Feature/ProfileUpdateRequestTest.php).

## [0.4.0] - Fasa 4: Gaji, Elaun, Potongan & Enjin Payroll — 2026-12-14

### Ditambah
- **Konfigurasi Elaun, Potongan & Pinjaman:**
  - Modul `AllowanceType` (`allowance_types`) dan `DeductionType` (`deduction_types`) boleh dikonfigurasi per cawangan dengan flag kelayakan KWSP, PERKESO, SIP, PCB serta jenis kiraan tetap (`fixed`) atau peratusan gaji pokok (`percent_of_basic`).
  - RelationManager `AllowancesRelationManager` dan `DeductionsRelationManager` pada rekod staf, termasuk sokongan **Pinjaman Beransuran** (`is_loan`, `total_loan_sen`, `remaining_balance_sen`, `loan_settled_at`) yang mengurangkan baki secara automatik setiap kali payroll dikunci dan menamatkan potongan apabila baki mencapai sifar.
  - Tindakan pukal **Kenaikan Gaji Tahunan** (`BulkAnnualIncrementAction`) pada senarai staf dengan rekod automatik ke `salary_histories` dan `service_events`.
- **Kerja Lebih Masa (OT) & Pro-rata:**
  - Modul `OvertimeRequest` (`overtime_requests`, `OvertimeRequestPolicy`, `OvertimeRequestResource`) dengan pengesanan automatik kategori hari (hari bekerja 1.5x, hari rehat Terengganu 2.0x, cuti umum 3.0x), semakan had gaji kelayakan OT boleh ubah (`payroll.ot_salary_cap_sen`), dan integrasi ke payroll apabila diluluskan (dikecualikan KWSP, tertakluk PERKESO/SIP/PCB).
  - Kalkulator komponen terasing di bawah `app/Services/Payroll/`: `EpfCalculator`, `SocsoCalculator`, `EisCalculator`, `PcbCalculator`, `OvertimeCalculator`, `ProrateCalculator` (menyokong `calendar_days`, `working_days`, dan `fixed_26`), `StatutoryLookupService`, `PayrollRunnerService`, dan `PayrollVarianceService`.
- **Jadual Kadar Berkanun Berversi & Enjin Payroll:**
  - Jadual `statutory_rate_tables` & `statutory_rate_rows` (`StatutoryRateTableResource`, `StatutoryRateSeeder`) untuk KWSP, PERKESO (Kategori 1 & 2, siling RM 6,000), dan SIP/EIS.
  - Aliran kerja `PayrollRun` (`Draf -> Dikira -> Diluluskan -> Dikunci`), sokongan *queued batch* (`ComputePayrollRunJob` melalui `Bus::batch`), **Off-Cycle Payroll** (`Bonus`, `FinalPay`, `Arrears` melalui `PayrollAdjustmentsRelationManager`), **Laporan Perbezaan (Variance)** berbanding bulan lepas, dan semakan amaran **gaji minimum** (`payroll.minimum_wage_sen`).
  - Prasarana awal Fasa 5: `MyPayslips`, paparan cetak slip gaji dwibahasa ([PayslipPrintController.php](file:///c:/Users/azmanyusop/Desktop/hrppn/hrppn/app/Http/Controllers/PayslipPrintController.php)) dengan ringkasan YTD, dan kemas kini `Dashboard`.
- **Ujian Pest:** Ditambah `PayrollCalculatorsTest` (15 kes unit kalkulator berkanun, OT, dan pro-rata), `PayrollAndPayslipTest`, dan `PhaseFourAdvancedPayrollTest`.

## [0.3.0] - Fasa 3: Pengurusan Cuti — 2026-12-14

### Ditambah
- **Kalendar Cuti Umum & Polisi Cuti:**
  - Modul `PublicHoliday` (`PublicHolidaySeeder` cuti kebangsaan & negeri Terengganu) dan penolakan automatik hari rehat mingguan Terengganu (Jumaat & Sabtu).
  - Modul `LeaveType`, `LeavePolicy` (berasaskan taraf jawatan, tempoh perkhidmatan, pro-rata staf baharu), `LeaveEntitlement` (janaan kelayakan tahunan, pelarasan manual beraudit `LeaveBalanceAdjustment`, dan tutup tahun bawa ke hadapan `carryForwardYearEnd`), serta `LeaveApplication` (kelulusan/penolakan/pembatalan dengan storan dokumen MC di disk `private` melalui Signed URL).
  - Portal `MyLeaves`, halaman `LeaveCalendar`, dan integrasi automatik potongan **Cuti Tanpa Gaji** ke dalam `PayrollRunnerService`.
- **Ujian Pest:** Ditambah `LeaveManagementTest` menguji kiraan hari bekerja Terengganu, polisi cuti, pelarasan beraudit, bawa hadapan tutup tahun, dan potongan cuti tanpa gaji.

## [0.2.0] - Fasa 2: Organisasi & Staf — 2026-12-14

### Ditambah
- **Struktur Organisasi:**
  - Modul `Department` (`departments`), `Unit` (`units`), `Position` (`positions` dengan `approved_headcount`, kiraan diisi & kekosongan) diasingkan mengikut cawangan (`BelongsToBranch`).
  - Modul `Grade` (`grades` — pilihan, medan gaji nullable) dan `EmploymentType` (`employment_types` — 7 taraf jawatan rasmi dengan flag kelayakan KWSP/PERKESO/SIP/Cuti/Elaun).
- **Pengurusan Staf & PDPA:**
  - Pemisahan rekod orang (`Employee`) dan rekod perkhidmatan per cawangan (`Employment` dengan `unique(branch_id, staff_no)`).
  - Penyulitan PDPA (`ic_no`, `passport_no`, `income_tax_no`, `bank_account_no`), `ic_no_hash` unik global, serta paparan bertopeng (`XXXXXX-XX-1234` & `••••1234`) bagi peranan tidak berkuasa.
  - Penguraian automatik No. KP Malaysia (`MalaysianIcParser`) untuk tarikh lahir, jantina, dan tarikh bersara (umur 60 tahun), serta pengendalian wang tepat dalam sen (`MoneyHelper` + `brick/money`).
  - Pengurusan keluarga & kelayakan melalui RelationManager: Pasangan, Anak (pelepasan PCB), Waris Kecemasan, Pendidikan, dan Pengalaman Kerja.
  - Storan dokumen staf (`EmployeeDocument`) pada disk `private` dengan amaran tarikh luput dan muat turun melalui Signed URL + `EmployeeDocumentPolicy` ([EmployeeDocumentController.php](file:///c:/Users/clien/OneDrive/Desktop/hrppn/app/Http/Controllers/EmployeeDocumentController.php)).
- **Sejarah Gaji, Sejarah Perkhidmatan, Pertukaran Cawangan & Penamatan:**
  - `UpdateBasicSalaryAction`, `RecordServiceEventAction`, `RequestBranchTransferAction`, `ApproveBranchTransferAction`, dan `TerminateEmploymentAction` (menggunakan database transaction).
  - Aliran pertukaran cawangan (`BranchTransferResource`): permohonan PPK asal → kelulusan HR PPN → arkib automatik rekod lama (`is_archived = true`, baca sahaja) & penciptaan rekod aktif di PPK baharu.
- **Import Pukal Excel & Seeder Demo:**
  - `EmployeeTemplateExport` dan `EmployeesImport` (`maatwebsite/excel`) dengan validasi per baris dan laporan ralat.
  - Seeder `EmploymentTypeSeeder`, `OrganizationSeeder`, dan `EmployeeSeeder` (30 staf demo merentas 4 cawangan tanpa gred wajib).
- **Ujian Pest:** Ditambah `MalaysianIcAndMoneyTest` dan `PhaseTwoOrganizationAndStaffTest` (jumlah 28 ujian, 136 assertions lulus bersama Pint & Larastan level 6).

## [0.1.0] - Fasa 1: Asas (Foundation) — 2026-12-14

### Ditambah
- **Teras Laravel 13 & Filament v5:** Panel `/admin` dengan sokongan multi-tenancy berasaskan cawangan (`/admin/{branch:code}`) dan tetapan zon waktu `Asia/Kuala_Lumpur`, format tarikh `d/m/Y`, mata wang `MYR`.
- **Tema Tersuai "Peladang Green":** Konfigurasi tema CSS Vite (`resources/css/filament/admin/theme.css`) dengan warna Emerald `#15803D`, Emas Padi `#CA8A04`, fon `Plus Jakarta Sans`, mod gelap, lencana cawangan di topbar, dan halaman log masuk berjenama.
- **Dwibahasa (BM & EN):** Fail terjemahan `lang/ms/hrppn.php` dan `lang/en/hrppn.php` (lalai `ms`), penukar bahasa di topbar (`POST /locale/{locale}`), dan penyimpanan ke `users.locale`.
- **Pengasingan Data Multi-Cawangan:**
  - Jadual `branches` dan pivot `branch_user` dengan sokongan hari rehat mingguan boleh ubah (lalai Terengganu: Jumaat & Sabtu).
  - Trait `BelongsToBranch` dengan Global Scope (`branch`) dan auto-isian `branch_id` daripada `BranchContext` semasa `creating`.
  - Middleware `SetBranchContext` untuk menyegerakkan `BranchContext` dan `PermissionRegistrar` team ID bagi setiap permintaan tenant.
  - Polisi `BranchPolicy`, `UserPolicy`, `SettingPolicy`, `ActivityPolicy`, dan `RolePolicy`.
- **RBAC & Keselamatan:**
  - `spatie/laravel-permission` dengan `teams = true` (`team_foreign_key = branch_id`) dan `filament-shield` bagi 8 peranan rasmi sistem.
  - 2FA TOTP wajib (`EnsureTwoFactorEnabled`) bagi `Super Admin`, `HR PPN`, dan `Pentadbir Cawangan`.
  - Auto-logout tidak aktif (`EnforceSessionTimeout`), polisi kata laluan kukuh, dan log peristiwa pengesahan (`LogAuthenticationActivity`).
- **Audit Trail & Tetapan Sistem:**
  - Model `Activity` dan `ActivityResource` (baca sahaja) bertanda `branch_id`.
  - Model `Setting`, `SettingsService` (sokongan global fallback & penyulitan nilai), dan `SettingResource`.
- **Seeder Demo & Ujian Pest:**
  - Seeder `BranchSeeder`, `RoleAndPermissionSeeder`, `UserSeeder`, dan `SettingSeeder`.
  - 18 ujian automatik Pest (`BranchIsolationTest`, `AuthenticationAndSecurityTest`, `LocalizationTest`, `AuditLogAndSettingsTest`, `ExampleTest`) — semua lulus bersama Pint & Larastan (level 6).
