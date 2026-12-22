<?php
/**
 * Internationalization (i18n) module
 *
 * Supports: English (en), Spanish (es)
 * Default:  English
 * Detection priority: URL ?lang= → Session → Browser Accept-Language → 'en'
 */

require_once __DIR__ . '/config.php'; // starts the session, which stores the chosen language

// ---------------------------------------------------------------------------
// Language detection
// ---------------------------------------------------------------------------
function detectLanguage(): string
{
    // 1. Explicit switch via URL parameter
    if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'es'], true)) {
        $_SESSION['lang'] = $_GET['lang'];
        return $_GET['lang'];
    }

    // 2. Previously selected (stored in session)
    if (!empty($_SESSION['lang']) && in_array($_SESSION['lang'], ['en', 'es'], true)) {
        return $_SESSION['lang'];
    }

    // 3. Browser Accept-Language header
    $accept = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
    if (preg_match('/^es/i', $accept)) {
        $_SESSION['lang'] = 'es';
        return 'es';
    }

    // 4. Default
    $_SESSION['lang'] = 'en';
    return 'en';
}

$GLOBALS['_app_lang'] = detectLanguage();

function currentLang(): string
{
    return $GLOBALS['_app_lang'];
}

// ---------------------------------------------------------------------------
// Translation helper
// ---------------------------------------------------------------------------
function t(string $key): string
{
    global $_translations;
    $lang = currentLang();
    return $_translations[$lang][$key] ?? $_translations['en'][$key] ?? $key;
}

// ---------------------------------------------------------------------------
// Language-switcher widget (HTML)
// ---------------------------------------------------------------------------
function langSwitcher(string $variant = ''): string
{
    $current = currentLang();
    $params  = $_GET;

    $params['lang'] = 'en';
    $enUrl = '?' . http_build_query($params);
    $params['lang'] = 'es';
    $esUrl = '?' . http_build_query($params);

    $enActive = $current === 'en' ? ' active' : '';
    $esActive = $current === 'es' ? ' active' : '';
    $extra    = $variant ? ' lang-switcher--' . $variant : '';

    return '<div class="lang-switcher' . $extra . '">'
         . '<a href="' . htmlspecialchars($enUrl, ENT_QUOTES, 'UTF-8') . '" class="lang-option' . $enActive . '">EN</a>'
         . '<span class="lang-sep">|</span>'
         . '<a href="' . htmlspecialchars($esUrl, ENT_QUOTES, 'UTF-8') . '" class="lang-option' . $esActive . '">ES</a>'
         . '</div>';
}

// ---------------------------------------------------------------------------
// Translations dictionary
// ---------------------------------------------------------------------------
$_translations = [

// =========================================================================
// ENGLISH
// =========================================================================
'en' => [

    // ---- General / Shared ------------------------------------------------
    'app_name'              => 'Workforce Management',
    'email'                 => 'Email',
    'password'              => 'Password',
    'login'                 => 'Log In',
    'logout'                => 'Log Out',
    'employee'              => 'Employee',
    'type'                  => 'Type',
    'date'                  => 'Date',
    'time'                  => 'Time',
    'location'              => 'Location',
    'photo'                 => 'Photo',
    'actions'               => 'Actions',
    'all'                   => 'All',
    'clock_in'              => 'Clock In',
    'clock_out'             => 'Clock Out',
    'view_map'              => '📍 View map',
    'no_location'           => 'No location',
    'name'                  => 'Name',
    'delete'                => 'Delete',

    // ---- Portal (index.php) ----------------------------------------------
    'portal_title'          => 'Access Portal | Attendance Control',
    'portal_subtitle'       => 'Attendance & Schedule Control System',
    'select_role'           => 'Select your access profile',
    'role_employee'         => 'Employee',
    'role_employee_desc'    => 'Clock in/out and view your assigned schedule for today.',
    'enter_as_employee'     => 'Enter as Employee',
    'role_scheduler'        => 'Scheduler',
    'role_scheduler_desc'   => 'Manage weekly schedules and assign days off for the team.',
    'enter_as_scheduler'    => 'Enter as Scheduler',
    'role_admin'            => 'Administrator',
    'role_admin_desc'       => 'Manage users, audit attendance records and export CSV reports.',
    'enter_as_admin'        => 'Enter as Administrator',

    // ---- Employee Panel (empleado.php) -----------------------------------
    'invalid_credentials'   => 'Invalid credentials.',
    'invalid_record_type'   => 'Invalid record type.',
    'clock_in_success'      => 'Clock-in recorded successfully.',
    'clock_out_success'     => 'Clock-out recorded successfully.',
    'not_registered'        => 'Not registered',
    'working'               => 'Working',
    'out_of_office'         => 'Out of office',
    'employee_mode'         => 'Employee Mode',
    'identify_hint'         => 'Log in to record your attendance.',
    'go_admin_panel'        => '🔐 Go to admin panel',
    'employee_access'       => 'Employee Access',
    'logged_in_as'          => 'Logged in as:',
    'mandatory_timezone'    => 'Mandatory timezone:',
    'admin_panel_link'      => '🔐 Admin panel',
    'loading_date'          => 'Loading date...',
    'my_schedule_today'     => '📅 My Schedule (Today)',
    'no_schedule_today'     => 'You have no schedule assigned for today.',
    'day_off'               => 'Day off',
    'late_alert'            => '⚠️ YOU HAVE NOT CLOCKED IN AND YOUR SHIFT HAS STARTED.',
    'your_current_status'   => 'Your Current Status',
    'your_last_record'      => 'Your Last Record',
    'record_attendance'     => '📝 Record Attendance',
    'photo_evidence'        => 'Photo evidence *',
    'photo_hint'            => 'You can take the photo from your phone or upload it from your computer.',
    'user_location'         => 'User location',
    'getting_location'      => 'Getting location...',
    'btn_clock_in'          => '🌅 Clock In',
    'btn_clock_out'         => '🌙 Clock Out',
    'today_records'         => '📋 My Records Today',
    'no_records_today'      => 'No records for today.',
    'geo_captured'          => 'Location captured successfully.',
    'geo_error'             => 'Could not get location: ',
    'geo_unsupported'       => 'Browser does not support geolocation.',

    // ---- Admin Login -----------------------------------------------------
    'admin_login_title'     => 'Administrator Login',
    'admin_access'          => 'Admin Access',
    'password_required_badge' => 'Password required',
    'enter_panel'           => 'Enter panel',
    'invalid_user_pass'     => 'Incorrect username or password.',
    'username'              => 'Username',
    'enter_panel_btn'       => 'Enter panel',

    // ---- Admin Dashboard -------------------------------------------------
    'admin_panel_title'     => 'Admin Panel',
    'user_label'            => 'User:',
    'record_deleted'        => 'Attendance record deleted successfully.',
    'employee_access_deleted' => 'Employee access revoked and deleted.',
    'timezone_notice'       => 'All records are stored with the configured timezone',
    'export_csv'            => '📥 Export CSV',
    'view_public_portal'    => '👤 View public portal',
    'employee_management'   => '👥 Employee Management (Access)',
    'add_new_employee'      => 'Add New Employee',
    'full_name'             => 'Full name',
    'name_placeholder'      => 'E.g. John Smith',
    'email_user'            => 'Email (Username)',
    'secure_password'       => 'Secure password',
    'create_access'         => '➕ Create Access',
    'active_employees'      => 'Active Employees',
    'email_col'             => 'Email',
    'action'                => 'Action',
    'no_employees'          => 'No employees registered.',
    'delete_btn'            => 'Delete',
    'confirm_delete_employee' => 'Are you sure you want to delete this employee\'s access? They will no longer be able to record attendance.',
    'total_filtered'        => 'Total filtered employees',
    'present_today'         => 'Present today',
    'avg_hours'             => 'Average hours',
    'attendance_filters'    => '🔍 Attendance Filters',
    'apply_filters'         => 'Apply filters',
    'daily_summary'         => '📅 Daily Summary',
    'no_records_date'       => 'No records for this date.',
    'duration'              => 'Duration',
    'detailed_records'      => '📊 Detailed Records',
    'no_records'            => 'No records.',
    'confirm_delete_record' => 'Delete this record?',
    'all_fields_required'   => 'All fields are required to create the employee.',
    'email_already_exists'  => 'That email is already registered in the system.',
    'employee_created'      => 'Employee \'%s\' created.',

    // ---- CSV Export ------------------------------------------------------
    'csv_name'              => 'Name',
    'csv_type'              => 'Type',
    'csv_date'              => 'Date',
    'csv_time'              => 'Time',
    'csv_latitude'          => 'Latitude',
    'csv_longitude'         => 'Longitude',
    'csv_accuracy'          => 'Accuracy',
    'csv_timezone'          => 'Timezone',
    'csv_place'             => 'Place',
    'csv_place_distance'    => 'Distance (m)',
    'csv_area'              => 'Area',

    // ---- Scheduler Login -------------------------------------------------
    'scheduler_access'      => '📅 Scheduler Access',
    'incorrect_credentials' => 'Incorrect credentials.',
    'enter_btn'             => 'Log In',

    // ---- Scheduler Panel -------------------------------------------------
    'scheduler_panel'       => 'Scheduler Panel',
    'select_week_employee'  => '1. Select Week and Employee',
    'any_date_in_week'      => 'Any date in the week to manage',
    'assign_schedules'      => '2. Assign Schedules (Week of %s)',
    'day_sunday'            => 'Sunday',
    'day_monday'            => 'Monday',
    'day_tuesday'           => 'Tuesday',
    'day_wednesday'         => 'Wednesday',
    'day_thursday'          => 'Thursday',
    'day_friday'            => 'Friday',
    'day_saturday'          => 'Saturday',
    'save_weekly_schedule'  => 'Save Weekly Schedule',
    'schedule_updated'      => 'Weekly schedules for %s updated successfully.',

    // ---- functions.php error messages ------------------------------------
    'photo_required'        => 'You must upload a valid photo.',
    'photo_upload_error'    => 'The server couldn\'t receive the photo. Try again, and tell your administrator if it keeps happening.',
    'photo_format'          => 'Only JPG, PNG or WEBP images are allowed.',
    'photo_save_error'      => 'Could not save the photo.',

    // ---- Security (CSRF) ---------------------------------------------------
    'csrf_failed'           => 'This form expired or was sent from another site, so nothing was saved. Reload the form and try again.',
    'request_too_large'     => 'What you sent is larger than the server accepts, so nothing was saved. Try a smaller photo.',
    'reload_form'           => 'Reload the form',

    // ---- Accounts and passwords --------------------------------------------
    'change_password'       => 'Change password',
    'choose_your_password'  => 'Choose your password',
    'must_change_password_hint'=> 'You signed in with a temporary password. Choose your own to continue.',
    'current_password'      => 'Current password',
    'temporary_password'    => 'Temporary password',
    'new_password'          => 'New password',
    'confirm_password'      => 'Repeat the new password',
    'password_rules'        => 'At least %d characters. A short sentence is easier to remember than a jumble.',
    'save_password'         => 'Save password',
    'back'                  => 'Back',
    'current_password_wrong'=> 'The current password isn\'t right.',
    'password_same_as_current'=> 'The new password must be different from the current one.',
    'password_changed'      => 'Your password was changed.',
    'password_too_short'    => 'The password needs at least %d characters.',
    'password_too_long'     => 'The password is too long (72 bytes at most).',
    'password_known_default'=> 'That password was published as a default; choose another one.',
    'password_mismatch'     => 'The two new passwords don\'t match.',
    'setup_title'           => 'Create the administrator account',
    'setup_hint'            => 'There is no administrator yet. The account you create here manages employees, schedulers and records. This page closes once it exists.',
    'setup_create'          => 'Create administrator',
    'setup_done'            => 'Administrator created. Add your employees and schedulers below.',
    'username_rules'        => 'The username needs 3 to 40 letters, digits, dots, dashes or underscores.',
    'email_invalid'         => 'That doesn\'t look like an email address.',
    'password_reset_done'   => 'New temporary password for %s.',
    'scheduler_created'     => 'Scheduler account %s created.',
    'temporary_password_for'=> 'Temporary password for %s:',
    'temporary_password_hint'=> 'It is shown only now. Give it to them in person or by a private message; they\'ll choose their own when they sign in.',
    'temporary_password_note'=> 'The app makes a temporary password, shown once, and the person chooses their own at the first sign-in.',
    'scheduler_deleted'     => 'Scheduler account deleted.',
    'scheduler_accounts'    => '📅 Scheduler Accounts',
    'add_scheduler'         => 'Add Scheduler',
    'no_schedulers'         => 'No scheduler accounts yet.',
    'reset_password'        => 'Reset password',
    'confirm_reset_password'=> 'Give %s a new temporary password? Their current password stops working.',
    'confirm_delete_scheduler'=> 'Delete this scheduler account? It will no longer be able to sign in.',

    // ---- Sign-in throttling ------------------------------------------------
    'too_many_attempts'     => 'Too many failed attempts. Try again in %d minutes.',
    'too_many_attempts_one' => 'Too many failed attempts. Try again in a minute.',
    'failed_admin_signins'  => '⚠️ %d failed administrator sign-ins in the last 24 hours.',
    'failed_admin_signins_one'=> '⚠️ 1 failed administrator sign-in in the last 24 hours.',

    // ---- Employees by id ---------------------------------------------------
    'access_removed_label'  => 'access removed',
    'unlinked_history_label'=> 'history without an account',
    'employee_reactivated'  => 'Employee \'%s\' reactivated; their earlier records are theirs again.',

    // ---- Daily summary -----------------------------------------------------
    'open_since'            => 'Open since %s',
    'unmatched_out_one'     => '1 clock-out without a clock-in',
    'unmatched_out'         => '%d clock-outs without a clock-in',
    'first_clock_in'        => 'First clock-in',
    'last_clock_out'        => 'Last clock-out',
    'time_worked'           => 'Time worked',

    // ---- Punch order -------------------------------------------------------
    'already_clocked_in'    => 'You\'re already clocked in. Clock out first.',
    'not_clocked_in'        => 'You haven\'t clocked in, so there\'s no shift to clock out of.',

    // ---- Schedule checks ---------------------------------------------------
    'schedule_wrong_week'   => 'The days sent don\'t match the week shown (%s). Reload the page and try again.',
    'schedule_needs_both'   => '%s: a working day needs a start and an end time. Leave both blank for no shift, or mark the day off.',
    'schedule_bad_time'     => '%s: that isn\'t a valid time. Use HH:MM.',
    'schedule_zero_length'  => '%s: the shift starts and ends at the same time.',
    'schedule_too_long'     => '%s: the shift is longer than 16 hours. An end before the start means the shift ends the next day.',
    'schedule_unknown_employee'=> 'That employee doesn\'t exist or no longer has access. Nothing was saved.',
    'ends_next_day'         => 'Ends the next day',

    // ---- Photo uploads -----------------------------------------------------
    'photo_too_large'       => 'The photo is larger than %s, the most this server accepts. Take it at a lower resolution, or ask your administrator to raise the limit.',
    'photo_partial'         => 'The photo didn\'t finish uploading. Check your connection and try again.',
    'photo_limit_hint'      => 'JPEG, PNG or WebP, up to %s.',

    // ---- Location ----------------------------------------------------------
    'location_required'     => 'Your location is required to clock in or out. Allow location access for this site, wait for "Location captured", and try again.',
    'location_approximate'  => 'Approximate',

    // ---- Allowed places ----------------------------------------------------
    'allowed_places'        => '📍 Allowed Places',
    'places_none_mode'      => 'No places yet, so punches aren\'t checked. Add one to compare where each punch is made with where it should be.',
    'places_flag_mode'      => 'A punch made outside every place is saved and flagged below with the distance.',
    'places_refuse_mode'    => 'A punch made outside every place, or without a location, is refused.',
    'place_name'            => 'Place',
    'place_name_placeholder'=> 'E.g. Main office',
    'place_name_invalid'    => 'Give the place a name of up to 60 characters.',
    'place_coordinates'     => 'Coordinates',
    'place_coordinates_hint'=> 'In Google Maps, right-click the place and click its coordinates to copy them.',
    'place_coordinates_invalid'=> 'Those aren\'t valid coordinates. Write latitude and longitude like this: 39.7392, -104.9903',
    'place_location_captured'=> 'Location captured, ± %d m. If that\'s a lot, copy the coordinates from Google Maps instead.',
    'use_my_location'       => 'Use my current location',
    'place_radius'          => 'Radius in meters',
    'place_radius_invalid'  => 'The radius must be a whole number between %d and %d meters.',
    'radius_col'            => 'Radius',
    'add_place'             => 'Add place',
    'no_places'             => 'No places yet.',
    'place_added'           => 'Place \'%s\' added. It applies to the punches from now on.',
    'place_deleted'         => 'Place deleted. Earlier punches keep the result they had.',
    'confirm_delete_place'  => 'Delete the place %s? Earlier punches keep the result they had.',
    'outside_area'          => 'Outside · %s',
    'outside_filter'        => 'Outside the allowed places',
    'distance_from_place'   => '%s from %s',
    'outside_flagged'       => 'It was marked as outside the allowed places: %s from %s.',
    'outside_refused'       => 'You\'re outside the allowed places: %s from %s. Nothing was saved. If you are there, turn on your phone\'s precise location, reload the page and try again.',

    // ---- Pagination --------------------------------------------------------
    'pagination_showing'    => 'Showing %1$d–%2$d of %3$s',
    'page_previous'         => '← Previous',
    'page_next'             => 'Next →',

    // ---- Unexpected errors -------------------------------------------------
    'something_went_wrong'  => 'Something went wrong. Please try again, and tell your administrator if it keeps happening.',
    'try_again_link'        => 'Try again',

    // ---- Scheduler ---------------------------------------------------------
    'scheduler_badge'       => 'Scheduler: %s',

    // ---- Record types and counts -------------------------------------------
    'record_count_one'      => '%d record',
    'record_count'          => '%d records',
],

// =========================================================================
// SPANISH
// =========================================================================
'es' => [

    // ---- General / Shared ------------------------------------------------
    'app_name'              => 'Gestión de Personal',
    'email'                 => 'Correo electrónico',
    'password'              => 'Contraseña',
    'login'                 => 'Iniciar Sesión',
    'logout'                => 'Cerrar Sesión',
    'employee'              => 'Empleado',
    'type'                  => 'Tipo',
    'date'                  => 'Fecha',
    'time'                  => 'Hora',
    'location'              => 'Ubicación',
    'photo'                 => 'Foto',
    'actions'               => 'Acciones',
    'all'                   => 'Todos',
    'clock_in'              => 'Entrada',
    'clock_out'             => 'Salida',
    'view_map'              => '📍 Ver mapa',
    'no_location'           => 'Sin ubicación',
    'name'                  => 'Nombre',
    'delete'                => 'Eliminar',

    // ---- Portal (index.php) ----------------------------------------------
    'portal_title'          => 'Portal de Accesos | Control de Asistencia',
    'portal_subtitle'       => 'Sistema de Control de Asistencia y Horarios',
    'select_role'           => 'Selecciona tu perfil de acceso',
    'role_employee'         => 'Empleado',
    'role_employee_desc'    => 'Registra tus entradas, salidas y visualiza tu horario asignado del día.',
    'enter_as_employee'     => 'Ingresar como Empleado',
    'role_scheduler'        => 'Planificador',
    'role_scheduler_desc'   => 'Gestiona los horarios semanales y asigna los días libres del equipo.',
    'enter_as_scheduler'    => 'Ingresar como Planificador',
    'role_admin'            => 'Administrador',
    'role_admin_desc'       => 'Gestiona usuarios, audita las asistencias y exporta reportes en CSV.',
    'enter_as_admin'        => 'Ingresar como Administrador',

    // ---- Employee Panel (empleado.php) -----------------------------------
    'invalid_credentials'   => 'Credenciales inválidas.',
    'invalid_record_type'   => 'Tipo de registro inválido.',
    'clock_in_success'      => 'Entrada registrada correctamente.',
    'clock_out_success'     => 'Salida registrada correctamente.',
    'not_registered'        => 'No registrado',
    'working'               => 'Trabajando',
    'out_of_office'         => 'Fuera de oficina',
    'employee_mode'         => 'Modo Empleado',
    'identify_hint'         => 'Identifícate para registrar tu asistencia.',
    'go_admin_panel'        => '🔐 Ir al panel administrador',
    'employee_access'       => 'Acceso de Empleados',
    'logged_in_as'          => 'Sesión iniciada como:',
    'mandatory_timezone'    => 'Hora obligatoria:',
    'admin_panel_link'      => '🔐 Panel admin',
    'loading_date'          => 'Cargando fecha...',
    'my_schedule_today'     => '📅 Mi Horario (Hoy)',
    'no_schedule_today'     => 'No tienes un horario asignado para hoy.',
    'day_off'               => 'Día libre',
    'late_alert'            => '⚠️ NO HAS REGISTRADO ENTRADA Y YA PASÓ TU HORA.',
    'your_current_status'   => 'Tu Estado Actual',
    'your_last_record'      => 'Tu Último Registro',
    'record_attendance'     => '📝 Registrar asistencia',
    'photo_evidence'        => 'Foto evidencia *',
    'photo_hint'            => 'Puede tomar la foto desde el celular o subirla desde el equipo.',
    'user_location'         => 'Ubicación del usuario',
    'getting_location'      => 'Intentando obtener ubicación...',
    'btn_clock_in'          => '🌅 Registrar entrada',
    'btn_clock_out'         => '🌙 Registrar salida',
    'today_records'         => '📋 Mis registros de hoy',
    'no_records_today'      => 'No hay registros para hoy.',
    'geo_captured'          => 'Ubicación capturada correctamente.',
    'geo_error'             => 'No se pudo obtener la ubicación: ',
    'geo_unsupported'       => 'El navegador no soporta geolocalización.',

    // ---- Admin Login -----------------------------------------------------
    'admin_login_title'     => 'Inicio de sesión del administrador',
    'admin_access'          => 'Acceso Administrador',
    'password_required_badge' => 'Contraseña obligatoria',
    'enter_panel'           => 'Ingresar al panel',
    'invalid_user_pass'     => 'Usuario o contraseña incorrectos.',
    'username'              => 'Usuario',
    'enter_panel_btn'       => 'Entrar al panel',

    // ---- Admin Dashboard -------------------------------------------------
    'admin_panel_title'     => 'Panel Administrador',
    'user_label'            => 'Usuario:',
    'record_deleted'        => 'Registro de asistencia eliminado correctamente.',
    'employee_access_deleted' => 'Acceso de empleado revocado y eliminado.',
    'timezone_notice'       => 'Todos los registros están guardados con la zona horaria configurada',
    'export_csv'            => '📥 Exportar CSV',
    'view_public_portal'    => '👤 Ver portal público',
    'employee_management'   => '👥 Gestión de Empleados (Accesos)',
    'add_new_employee'      => 'Añadir Nuevo Empleado',
    'full_name'             => 'Nombre completo',
    'name_placeholder'      => 'Ej. Carlos Perez',
    'email_user'            => 'Correo electrónico (Usuario)',
    'secure_password'       => 'Contraseña segura',
    'create_access'         => '➕ Crear Acceso',
    'active_employees'      => 'Empleados Activos',
    'email_col'             => 'Correo',
    'action'                => 'Acción',
    'no_employees'          => 'No hay empleados registrados.',
    'delete_btn'            => 'Borrar',
    'confirm_delete_employee' => '¿Seguro que deseas eliminar el acceso de este empleado? Ya no podrá registrar asistencia.',
    'total_filtered'        => 'Total empleados filtrados',
    'present_today'         => 'Presentes hoy',
    'avg_hours'             => 'Promedio de horas',
    'attendance_filters'    => '🔍 Filtros de Asistencia',
    'apply_filters'         => 'Aplicar filtros',
    'daily_summary'         => '📅 Resumen del día',
    'no_records_date'       => 'No hay registros para esta fecha.',
    'duration'              => 'Duración',
    'detailed_records'      => '📊 Registros detallados',
    'no_records'            => 'No hay registros.',
    'confirm_delete_record' => '¿Desea eliminar este registro?',
    'all_fields_required'   => 'Todos los campos son obligatorios para crear el empleado.',
    'email_already_exists'  => 'Ese correo ya está registrado en el sistema.',
    'employee_created'      => 'Empleado \'%s\' creado.',

    // ---- CSV Export ------------------------------------------------------
    'csv_name'              => 'Nombre',
    'csv_type'              => 'Tipo',
    'csv_date'              => 'Fecha',
    'csv_time'              => 'Hora',
    'csv_latitude'          => 'Latitud',
    'csv_longitude'         => 'Longitud',
    'csv_accuracy'          => 'Exactitud',
    'csv_timezone'          => 'Zona Horaria',
    'csv_place'             => 'Lugar',
    'csv_place_distance'    => 'Distancia (m)',
    'csv_area'              => 'Área',

    // ---- Scheduler Login -------------------------------------------------
    'scheduler_access'      => '📅 Acceso del planificador',
    'incorrect_credentials' => 'Credenciales incorrectas.',
    'enter_btn'             => 'Ingresar',

    // ---- Scheduler Panel -------------------------------------------------
    'scheduler_panel'       => 'Panel del planificador',
    'select_week_employee'  => '1. Seleccionar Semana y Empleado',
    'any_date_in_week'      => 'Cualquier fecha de la semana a gestionar',
    'assign_schedules'      => '2. Asignar Horarios (Semana del %s)',
    'day_sunday'            => 'Domingo',
    'day_monday'            => 'Lunes',
    'day_tuesday'           => 'Martes',
    'day_wednesday'         => 'Miércoles',
    'day_thursday'          => 'Jueves',
    'day_friday'            => 'Viernes',
    'day_saturday'          => 'Sábado',
    'save_weekly_schedule'  => 'Guardar horario semanal',
    'schedule_updated'      => 'Horarios semanales de %s actualizados correctamente.',

    // ---- functions.php error messages ------------------------------------
    'photo_required'        => 'Debe subir una fotografía válida.',
    'photo_upload_error'    => 'El servidor no pudo recibir la foto. Inténtalo de nuevo, y avisa al administrador si sigue pasando.',
    'photo_format'          => 'Solo se permiten imágenes JPG, PNG o WEBP.',
    'photo_save_error'      => 'No se pudo guardar la fotografía.',

    // ---- Security (CSRF) ---------------------------------------------------
    'csrf_failed'           => 'Este formulario caducó o se envió desde otro sitio, así que no se guardó nada. Recarga el formulario e inténtalo de nuevo.',
    'request_too_large'     => 'Lo que enviaste supera lo que acepta el servidor, así que no se guardó nada. Prueba con una foto más pequeña.',
    'reload_form'           => 'Recargar el formulario',

    // ---- Accounts and passwords --------------------------------------------
    'change_password'       => 'Cambiar contraseña',
    'choose_your_password'  => 'Elige tu contraseña',
    'must_change_password_hint'=> 'Entraste con una contraseña temporal. Elige la tuya para continuar.',
    'current_password'      => 'Contraseña actual',
    'temporary_password'    => 'Contraseña temporal',
    'new_password'          => 'Contraseña nueva',
    'confirm_password'      => 'Repite la contraseña nueva',
    'password_rules'        => 'Al menos %d caracteres. Una frase corta se recuerda mejor que un revoltijo.',
    'save_password'         => 'Guardar contraseña',
    'back'                  => 'Volver',
    'current_password_wrong'=> 'La contraseña actual no es correcta.',
    'password_same_as_current'=> 'La contraseña nueva debe ser distinta de la actual.',
    'password_changed'      => 'Tu contraseña se cambió.',
    'password_too_short'    => 'La contraseña necesita al menos %d caracteres.',
    'password_too_long'     => 'La contraseña es demasiado larga (72 bytes como máximo).',
    'password_known_default'=> 'Esa contraseña se publicó como predeterminada; elige otra.',
    'password_mismatch'     => 'Las dos contraseñas nuevas no coinciden.',
    'setup_title'           => 'Crear la cuenta de administrador',
    'setup_hint'            => 'Todavía no hay administrador. La cuenta que crees aquí gestiona empleados, planificadores y registros. Esta página se cierra en cuanto exista.',
    'setup_create'          => 'Crear administrador',
    'setup_done'            => 'Administrador creado. Agrega abajo a tus empleados y planificadores.',
    'username_rules'        => 'El usuario necesita de 3 a 40 letras, números, puntos, guiones o guiones bajos.',
    'email_invalid'         => 'Eso no parece una dirección de correo.',
    'password_reset_done'   => 'Nueva contraseña temporal para %s.',
    'scheduler_created'     => 'Cuenta de planificador %s creada.',
    'temporary_password_for'=> 'Contraseña temporal para %s:',
    'temporary_password_hint'=> 'Solo se muestra ahora. Entrégasela en persona o por un mensaje privado; elegirá la suya al iniciar sesión.',
    'temporary_password_note'=> 'La app genera una contraseña temporal, que se muestra una vez, y la persona elige la suya al iniciar sesión por primera vez.',
    'scheduler_deleted'     => 'Cuenta de planificador eliminada.',
    'scheduler_accounts'    => '📅 Cuentas de planificador',
    'add_scheduler'         => 'Agregar planificador',
    'no_schedulers'         => 'Todavía no hay cuentas de planificador.',
    'reset_password'        => 'Restablecer contraseña',
    'confirm_reset_password'=> '¿Dar a %s una contraseña temporal nueva? Su contraseña actual dejará de funcionar.',
    'confirm_delete_scheduler'=> '¿Eliminar esta cuenta de planificador? Ya no podrá iniciar sesión.',

    // ---- Sign-in throttling ------------------------------------------------
    'too_many_attempts'     => 'Demasiados intentos fallidos. Vuelve a intentarlo en %d minutos.',
    'too_many_attempts_one' => 'Demasiados intentos fallidos. Vuelve a intentarlo en un minuto.',
    'failed_admin_signins'  => '⚠️ %d intentos fallidos de entrar como administrador en las últimas 24 horas.',
    'failed_admin_signins_one'=> '⚠️ 1 intento fallido de entrar como administrador en las últimas 24 horas.',

    // ---- Employees by id ---------------------------------------------------
    'access_removed_label'  => 'acceso eliminado',
    'unlinked_history_label'=> 'historial sin cuenta',
    'employee_reactivated'  => 'Empleado \'%s\' reactivado; sus registros anteriores vuelven a ser suyos.',

    // ---- Daily summary -----------------------------------------------------
    'open_since'            => 'Abierto desde las %s',
    'unmatched_out_one'     => '1 salida sin entrada',
    'unmatched_out'         => '%d salidas sin entrada',
    'first_clock_in'        => 'Primera entrada',
    'last_clock_out'        => 'Última salida',
    'time_worked'           => 'Tiempo trabajado',

    // ---- Punch order -------------------------------------------------------
    'already_clocked_in'    => 'Ya marcaste tu entrada. Marca primero tu salida.',
    'not_clocked_in'        => 'No has marcado entrada, así que no hay turno del que marcar salida.',

    // ---- Schedule checks ---------------------------------------------------
    'schedule_wrong_week'   => 'Los días enviados no coinciden con la semana mostrada (%s). Recarga la página e inténtalo de nuevo.',
    'schedule_needs_both'   => '%s: un día laboral necesita hora de inicio y de fin. Deja las dos en blanco para no asignar turno, o márcalo como día libre.',
    'schedule_bad_time'     => '%s: esa no es una hora válida. Usa HH:MM.',
    'schedule_zero_length'  => '%s: el turno empieza y termina a la misma hora.',
    'schedule_too_long'     => '%s: el turno dura más de 16 horas. Un fin anterior al inicio significa que el turno termina al día siguiente.',
    'schedule_unknown_employee'=> 'Ese empleado no existe o ya no tiene acceso. No se guardó nada.',
    'ends_next_day'         => 'Termina al día siguiente',

    // ---- Photo uploads -----------------------------------------------------
    'photo_too_large'       => 'La foto pesa más de %s, el máximo que acepta este servidor. Tómala con menos resolución, o pide al administrador que suba el límite.',
    'photo_partial'         => 'La foto no terminó de subirse. Revisa tu conexión e inténtalo de nuevo.',
    'photo_limit_hint'      => 'JPEG, PNG o WebP, hasta %s.',

    // ---- Location ----------------------------------------------------------
    'location_required'     => 'Se necesita tu ubicación para marcar. Permite el acceso a la ubicación para este sitio, espera a que diga "Ubicación capturada" e inténtalo de nuevo.',
    'location_approximate'  => 'Aproximada',

    // ---- Lugares permitidos ------------------------------------------------
    'allowed_places'        => '📍 Lugares permitidos',
    'places_none_mode'      => 'Aún no hay lugares, así que las marcaciones no se revisan. Agrega uno para comparar dónde se hace cada marcación con dónde debería hacerse.',
    'places_flag_mode'      => 'Una marcación hecha fuera de todos los lugares se guarda y se señala abajo con la distancia.',
    'places_refuse_mode'    => 'Una marcación hecha fuera de todos los lugares, o sin ubicación, se rechaza.',
    'place_name'            => 'Lugar',
    'place_name_placeholder'=> 'Ej. Oficina principal',
    'place_name_invalid'    => 'Ponle al lugar un nombre de hasta 60 caracteres.',
    'place_coordinates'     => 'Coordenadas',
    'place_coordinates_hint'=> 'En Google Maps, haz clic derecho en el lugar y luego clic en sus coordenadas para copiarlas.',
    'place_coordinates_invalid'=> 'Esas coordenadas no son válidas. Escribe la latitud y la longitud así: 39.7392, -104.9903',
    'place_location_captured'=> 'Ubicación capturada, ± %d m. Si es mucho, mejor copia las coordenadas de Google Maps.',
    'use_my_location'       => 'Usar mi ubicación actual',
    'place_radius'          => 'Radio en metros',
    'place_radius_invalid'  => 'El radio debe ser un número entero entre %d y %d metros.',
    'radius_col'            => 'Radio',
    'add_place'             => 'Agregar lugar',
    'no_places'             => 'Aún no hay lugares.',
    'place_added'           => 'Lugar \'%s\' agregado. Se aplica a las marcaciones desde ahora.',
    'place_deleted'         => 'Lugar eliminado. Las marcaciones anteriores conservan su resultado.',
    'confirm_delete_place'  => '¿Eliminar el lugar %s? Las marcaciones anteriores conservan su resultado.',
    'outside_area'          => 'Fuera · %s',
    'outside_filter'        => 'Fuera de los lugares permitidos',
    'distance_from_place'   => 'A %s de %s',
    'outside_flagged'       => 'Quedó señalada como fuera de los lugares permitidos: a %s de %s.',
    'outside_refused'       => 'Estás fuera de los lugares permitidos: a %s de %s. No se guardó nada. Si estás ahí, activa la ubicación precisa del teléfono, recarga la página e inténtalo de nuevo.',

    // ---- Pagination --------------------------------------------------------
    'pagination_showing'    => 'Mostrando %1$d–%2$d de %3$s',
    'page_previous'         => '← Anterior',
    'page_next'             => 'Siguiente →',

    // ---- Unexpected errors -------------------------------------------------
    'something_went_wrong'  => 'Algo salió mal. Inténtalo de nuevo, y avisa al administrador si sigue pasando.',
    'try_again_link'        => 'Intentar de nuevo',

    // ---- Scheduler ---------------------------------------------------------
    'scheduler_badge'       => 'Planificador: %s',

    // ---- Record types and counts -------------------------------------------
    'record_count_one'      => '%d registro',
    'record_count'          => '%d registros',
],

];
