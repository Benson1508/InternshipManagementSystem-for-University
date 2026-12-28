import { Platform } from 'react-native';
import * as SecureStore from 'expo-secure-store';
import Constants from 'expo-constants';

function getApiBaseUrl() {
  if (Platform.OS === 'web') return 'http://localhost/IMS/api';

  // Expo exposes the development server host. This works on a physical phone
  // because it uses the computer's LAN address, while localhost remains useful
  // for iOS simulators.
  const hostUri = Constants.expoConfig?.hostUri;
  const expoHost = hostUri?.split(':')[0];
  if (expoHost && expoHost !== 'localhost' && expoHost !== '127.0.0.1') {
    return `http://${expoHost}/IMS/api`;
  }

  return Platform.OS === 'android'
    ? 'http://10.0.2.2/IMS/api'
    : 'http://localhost/IMS/api';
}
let accessToken: string | null = null;
const TOKEN_KEY = 'ims_access_token';
const REFRESH_TOKEN_KEY = 'ims_refresh_token';
const ROLE_KEY = 'ims_account_role';
const SAVED_LOGINS_KEY = 'ims_saved_login_accounts';

type ApiResponse<T> = { success: boolean; message?: string } & T;
export type SavedLoginAccount = {
  accountType: 'student' | 'staff';
  identifier: string;
  password: string;
  label: string;
};
type NativeFileUpload = {
  uri: string;
  fileName?: string;
  fieldName: string;
  mimeType: string;
  parameters: Record<string, string>;
};

function getUploadMimeType(fileName: string, mimeType?: string | null) {
  if (mimeType) return mimeType;
  const extension = fileName.toLowerCase().split('.').pop() || '';
  return ({
    pdf: 'application/pdf',
    csv: 'text/csv',
    doc: 'application/msword',
    docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    xls: 'application/vnd.ms-excel',
    xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    jpg: 'image/jpeg',
    jpeg: 'image/jpeg',
    png: 'image/png',
    gif: 'image/gif',
    webp: 'image/webp',
  }[extension] || 'application/octet-stream');
}

async function request<T>(path: string, options: RequestInit = {}, nativeFileUpload?: NativeFileUpload): Promise<ApiResponse<T>> {
  if (!accessToken) {
    accessToken = await SecureStore.getItemAsync(TOKEN_KEY);
  }

  const apiBaseUrl = getApiBaseUrl();
  const send = async (token: string | null) => {
    try {
      const url = `${apiBaseUrl}/${path}`;
      const headers = {
        ...(token ? { Authorization: `Bearer ${token}`, 'X-Authorization': `Bearer ${token}` } : {}),
        ...(options.headers as Record<string, string> | undefined),
      };
      if (nativeFileUpload) {
        const formData = new FormData();
        const fileName = nativeFileUpload.fileName || nativeFileUpload.uri.split('/').pop() || 'upload';
        if (Platform.OS === 'web') {
          const fileResponse = await fetch(nativeFileUpload.uri);
          formData.append(nativeFileUpload.fieldName, await fileResponse.blob(), fileName);
        } else {
          formData.append(nativeFileUpload.fieldName, {
            uri: nativeFileUpload.uri,
            name: fileName,
            type: nativeFileUpload.mimeType,
          } as unknown as Blob);
        }
        Object.entries(nativeFileUpload.parameters).forEach(([name, value]) => formData.append(name, value));
        if (Platform.OS === 'web') {
          return await fetch(url, { method: 'POST', headers, body: formData });
        }
        return await new Promise<{ status: number; text: () => Promise<string> }>((resolve, reject) => {
          const xhr = new XMLHttpRequest();
          xhr.open('POST', url);
          Object.entries(headers).forEach(([name, value]) => xhr.setRequestHeader(name, value));
          xhr.onload = () => {
            if (xhr.status === 0) {
              reject(new Error('The upload request did not reach the server.'));
              return;
            }
            resolve({ status: xhr.status, text: async () => xhr.responseText });
          };
          xhr.onerror = () => reject(new Error('The upload request failed.'));
          xhr.onabort = () => reject(new Error('The upload request was cancelled.'));
          xhr.send(formData);
        });
      }
      return await fetch(url, {
      ...options,
      headers: {
        ...(options.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }),
        ...headers,
        ...(options.headers || {}),
      },
      });
    } catch (error) {
      const cause = error instanceof Error ? error.message : String(error);
      throw new Error(`Cannot reach ${apiBaseUrl}/${path}. Check that Apache is running, the phone can reach this computer, and the selected file is readable. ${cause}`);
    }
  };

  const readResponse = async (response: { status: number; text: () => Promise<string> }) => {
    const responseText = await response.text();
    let payload: ApiResponse<T>;
    try {
      payload = JSON.parse(responseText) as ApiResponse<T>;
    } catch {
      const details = responseText.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
      throw new Error(`IMS API returned HTTP ${response.status}: ${details || 'The server returned an empty response.'}`);
    }
    return { payload, status: response.status };
  };

  let { payload, status } = await readResponse(await send(accessToken));
  if (status === 401 && path !== 'auth/login.php' && path !== 'auth/refresh.php') {
    const refreshToken = await SecureStore.getItemAsync(REFRESH_TOKEN_KEY);
    if (refreshToken) {
      let refreshed: Response;
      try {
        refreshed = await fetch(`${apiBaseUrl}/auth/refresh.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ refresh_token: refreshToken }),
        });
      } catch {
        throw new Error(`Cannot reach the IMS API at ${apiBaseUrl}. Start Apache and ensure the device can reach your computer.`);
      }
      const refreshResult = await refreshed.json() as ApiResponse<{ token: string; refresh_token: string }>;
      if (refreshed.ok && refreshResult.success) {
        accessToken = refreshResult.token;
        await Promise.all([
          SecureStore.setItemAsync(TOKEN_KEY, refreshResult.token),
          SecureStore.setItemAsync(REFRESH_TOKEN_KEY, refreshResult.refresh_token),
        ]);
        ({ payload, status } = await readResponse(await send(accessToken)));
      } else {
        accessToken = null;
        await Promise.all([
          SecureStore.deleteItemAsync(TOKEN_KEY),
          SecureStore.deleteItemAsync(REFRESH_TOKEN_KEY),
          SecureStore.deleteItemAsync(ROLE_KEY),
        ]);
        throw new Error(refreshResult.message || 'Your session expired. Please sign in again.');
      }
    } else {
      accessToken = null;
      await Promise.all([
        SecureStore.deleteItemAsync(TOKEN_KEY),
        SecureStore.deleteItemAsync(ROLE_KEY),
      ]);
      throw new Error('Your saved session cannot be renewed. Please sign in again.');
    }
  }
  if (status < 200 || status >= 300 || !payload.success) {
    throw new Error(payload.message || 'The server could not complete the request.');
  }
  return payload;
}

export function login(identifier: string, password: string, accountType: 'student' | 'staff') {
  return request<{ token: string; refresh_token: string; user: { id: number; role: string; email: string | null; force_password_change: number } }>('auth/login.php', {
    method: 'POST',
    body: JSON.stringify(accountType === 'student'
      ? { account_type: accountType, student_number: identifier, password }
      : { account_type: accountType, email: identifier, password }),
  }).then((response) => {
    accessToken = response.token;
    return Promise.all([
      SecureStore.setItemAsync(TOKEN_KEY, response.token),
      SecureStore.setItemAsync(REFRESH_TOKEN_KEY, response.refresh_token),
      SecureStore.setItemAsync(ROLE_KEY, response.user.role),
    ]).then(() => response);
  });
}

export function requestPasswordReset(email: string) {
  return request<{ message: string }>('auth/forgot_password.php', {
    method: 'POST',
    body: JSON.stringify({ email }),
  });
}

export function resetPassword(code: string, newPassword: string) {
  return request<{ message: string }>('auth/reset_password.php', {
    method: 'POST',
    body: JSON.stringify({ code, new_password: newPassword }),
  });
}

export async function restoreSession() {
  accessToken = await SecureStore.getItemAsync(TOKEN_KEY);
  const role = await SecureStore.getItemAsync(ROLE_KEY);
  return accessToken ? role : null;
}

export async function logout() {
  accessToken = null;
  await SecureStore.deleteItemAsync(TOKEN_KEY);
  await SecureStore.deleteItemAsync(REFRESH_TOKEN_KEY);
  await SecureStore.deleteItemAsync(ROLE_KEY);
}

export async function getSavedLoginAccounts(): Promise<SavedLoginAccount[]> {
  const stored = await SecureStore.getItemAsync(SAVED_LOGINS_KEY);
  if (!stored) return [];
  try {
    const parsed: unknown = JSON.parse(stored);
    if (!Array.isArray(parsed)) return [];
    return parsed.filter((item): item is SavedLoginAccount =>
      item && (item.accountType === 'student' || item.accountType === 'staff') &&
      typeof item.identifier === 'string' && typeof item.password === 'string' && typeof item.label === 'string'
    );
  } catch {
    return [];
  }
}

export async function saveLoginAccount(account: SavedLoginAccount) {
  const accounts = await getSavedLoginAccounts();
  const updated = [account, ...accounts.filter((saved) =>
    saved.accountType !== account.accountType || saved.identifier !== account.identifier
  )].slice(0, 5);
  await SecureStore.setItemAsync(SAVED_LOGINS_KEY, JSON.stringify(updated), {
    keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY,
  });
}

export async function removeSavedLoginAccount(accountType: SavedLoginAccount['accountType'], identifier: string) {
  const accounts = await getSavedLoginAccounts();
  const updated = accounts.filter((saved) => saved.accountType !== accountType || saved.identifier !== identifier);
  await SecureStore.setItemAsync(SAVED_LOGINS_KEY, JSON.stringify(updated), {
    keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY,
  });
}

export function getPublicLanding() {
  return request<{
    site: { name: string; motto: string; logo_url: string };
    stats: {
      total_students: number;
      total_employers: number;
      total_internships: number;
      active_internships: number;
      completed_internships: number;
    };
    featured_opportunities: Array<{
      opportunity_id: number;
      title: string;
      description: string;
      academic_year: string;
      slots_available: number;
      company_name: string;
    }>;
    partners: Array<{ company_name: string; industry: string | null; website: string | null }>;
  }>(`public/site.php?_=${Date.now()}`);
}

export function getPublicOpportunities(search = '') {
  return request<{ opportunities: Array<{
    opportunity_id: number;
    title: string;
    description: string;
    academic_year: string;
    slots_available: number;
    start_date: string;
    end_date: string;
    location: string;
    company_name: string;
    industry: string | null;
  }> }>(`public/opportunities.php${search ? `?search=${encodeURIComponent(search)}` : ''}`);
}

export function getStudentDashboard() {
  return request<{
    student: {
      student_id: number;
      student_number: string;
      full_name: string;
      course: string;
      profile_photo: string | null;
      faculty_name: string;
      email: string;
      status: string;
    };
    stats: Record<string, number>;
    journey: { status: string; progress: number };
    next_steps: Array<{ key: string; title: string; description: string; complete: boolean; progress: number; route: string }>;
    applications: Array<{ application_id: number; company_name: string; title: string; status: string }>;
  }>('student/dashboard.php');
}

export function changePassword(currentPassword: string, newPassword: string) {
  return request<{ message: string }>('auth/change_password.php', {
    method: 'POST',
    body: JSON.stringify({ current_password: currentPassword, new_password: newPassword }),
  });
}

export function getAdminDashboard() {
  return request<{
    admin: { email: string; full_name: string | null; profile_photo: string | null; admin_scope: string | null; faculty_id: number | null };
    stats: Record<string, number>;
    pending_placement_count: number;
    pending_placements: Array<Record<string, string | number | null>>;
    pending_applications_count: number;
    dashboard_evaluation_count: number;
    pending_evaluations: Array<Record<string, string | number | null>>;
    approved_evaluations: Array<Record<string, string | number | null>>;
    pending_reports: Array<Record<string, string | number | null>>;
    recent_students: Array<Record<string, string | number | null>>;
    university_evaluations_enabled: boolean;
    university_evaluation_count: number;
    university_evaluations: Array<Record<string, string | number | null>>;
    unread_contact_message_count: number;
    recent_contact_messages: Array<Record<string, string | number | null>>;
    recent_internships: Array<Record<string, string | number | null>>;
    students_by_faculty: Array<Record<string, string | number | null>>;
    monthly_activity: Array<{ month: string; internships: number; students: number }>;
    recent_activities: Array<Record<string, string | number | null>>;
    combined_marks_preview: Array<Record<string, string | number | null>>;
    attendance_summary: {
      available: boolean;
      present_today: number;
      absent_today: number;
      needs_review: number;
      average_attendance: number;
    };
  }>('admin/dashboard.php');
}

export function getAdminStudents(search = '') {
  return request<{ students: Array<Record<string, string | number>> }>(`admin/students.php${search ? `?search=${encodeURIComponent(search)}` : ''}`);
}

export function getAdminEvaluations(status = '') {
  return request<{ evaluations: Array<Record<string, string | number>> }>(`admin/evaluations.php${status ? `?status=${status}` : ''}`);
}

export function getAdminReports(status = '') {
  return request<{ reports: Array<Record<string, string | number>> }>(`admin/reports.php${status ? `?status=${status}` : ''}`);
}

export function updateAdminEvaluation(evaluationId: number, action: 'approved' | 'rejected') {
  return request<{ message: string }>('admin/evaluations.php', {
    method: 'POST',
    body: JSON.stringify({ evaluation_id: evaluationId, action }),
  });
}

export type EvaluationFormType = 'employer' | 'university_supervisor' | 'presentation';
export function getAdminManageOptions() {
  return request<{ faculties: Array<Record<string, string | number>>; courses: Array<{ course: string }>; employers: Array<Record<string, string | number>>; students: Array<Record<string, string | number>>; opportunities: Array<Record<string, string | number>>; placements: Array<Record<string, string | number>>; eligible_student_count: number; permissions: { can_manage_faculties: boolean; can_create_employers: boolean; can_manage_supervisors: boolean; can_manage_opportunities: boolean } }>('admin/manage.php');
}

export type AdminStudentImportRow = {
  line_number: number;
  full_name: string;
  email: string;
  student_number: string;
  registration_number: string;
  course: string;
  faculty_id: number;
  faculty_name: string;
  phone: string;
  status: string;
  message: string;
};

export type AdminStudentImportResponse = {
  message: string;
  row_count: number;
  ready_count: number;
  error_count?: number;
  imported_count?: number;
  skipped_count?: number;
  emails_sent?: number;
  emails_failed?: number;
  rows?: AdminStudentImportRow[];
  results?: Array<{ full_name: string; email: string; email_sent: boolean; temporary_password: string }>;
};

export function importAdminStudents(
  file: { uri: string; name: string; mimeType?: string | null; file?: Blob },
  defaultFacultyId: number,
  action: 'preview' | 'import',
) {
  const path = `admin/students_import.php?action=${action}&default_faculty_id=${defaultFacultyId}`;
  if (Platform.OS === 'web' && file.file) {
    const body = new FormData();
    body.append('import_file', file.file, file.name);
    return request<AdminStudentImportResponse>(path, { method: 'POST', body });
  }

  return request<AdminStudentImportResponse>(path, { method: 'POST' }, {
    uri: file.uri,
    fieldName: 'import_file',
    mimeType: getUploadMimeType(file.name, file.mimeType),
    parameters: {},
  });
}

export function importAdminSupervisors(file: { uri: string; name: string; mimeType?: string | null; file?: Blob }) {
  const path = 'admin/supervisors_import.php';
  if (Platform.OS === 'web' && file.file) {
    const body = new FormData();
    body.append('import_file', file.file, file.name);
    return request<{
      message: string;
      row_count: number;
      ready_count: number;
      imported_count: number;
      skipped_count: number;
      emails_sent: number;
      emails_failed: number;
      results: { full_name: string; email: string; email_sent: boolean; temporary_password: string | null }[];
    }>(path, { method: 'POST', body });
  }

  return request<{
    message: string;
    row_count: number;
    ready_count: number;
    imported_count: number;
    skipped_count: number;
    emails_sent: number;
    emails_failed: number;
    results: { full_name: string; email: string; email_sent: boolean; temporary_password: string | null }[];
  }>(path, { method: 'POST' }, {
    uri: file.uri,
    fieldName: 'import_file',
    mimeType: getUploadMimeType(file.name, file.mimeType),
    parameters: {},
  });
}

export type AdminPendingInternshipOptions = {
  pending_count: number;
  unassigned_count: number;
  cycles: Array<{
    cycle_id: number;
    title: string;
    academic_year: string;
    target_year_of_study: number;
    start_date: string;
    end_date: string;
  }>;
};

export function getAdminPendingInternshipOptions() {
  return request<AdminPendingInternshipOptions>('admin/start_pending.php');
}

export function startAdminPendingInternships(data: {
  internship_start: string;
  internship_end: string;
  p1_start: string;
  p1_end: string;
  p2_start: string;
  p2_end: string;
  cycle_id?: number;
}) {
  return request<{
    message: string;
    started_count: number;
    unassigned_count: number;
    notification_failures: number;
  }>('admin/start_pending.php', {
    method: 'POST',
    body: JSON.stringify(data),
  });
}

export function performAdminAction(action: string, data: Record<string, string | number>) {
  return request<{ message: string; temporary_password?: string }>('admin/manage.php', { method: 'POST', body: JSON.stringify({ action, ...data }) });
}

export function performAdminModuleAction(action: string, data: Record<string, string | number | boolean>) {
  return request<{ message: string }>('admin/modules.php', { method: 'POST', body: JSON.stringify({ action, ...data }) });
}

export function getAdminModuleOptions(module: string, search = '', filters: { year?: number; faculty?: number | null; status?: string } = {}) {
  const params = new URLSearchParams({ module });
  if (search) params.set('search', search);
  if (filters.year) params.set('year', String(filters.year));
  if (filters.faculty) params.set('faculty', String(filters.faculty));
  if (filters.status) params.set('status', filters.status);
  return request<{
    rows?: Array<Record<string, string | number | boolean | null>>;
    stats?: Record<string, string | number>;
    monthly?: Array<Record<string, string | number>>;
    status_stats?: Record<string, Array<Record<string, string | number>>>;
    yearly_data?: Array<{ month: string | number; internships: string | number; students: string | number; evaluations: string | number }>;
    faculty_stats?: Array<Record<string, string | number>>;
    top_employers?: Array<Record<string, string | number | null>>;
    top_students?: Array<Record<string, string | number | null>>;
    industry_stats?: Array<Record<string, string | number | null>>;
    academic_years?: Array<Record<string, string | number | null>>;
    available_years?: number[];
    faculties?: Array<{ faculty_id: number; faculty_name: string }>;
    selected_year?: number;
    selected_faculty?: number | null;
    settings?: Record<string, string | number | null>;
    profile?: Record<string, string | number | null>;
    read_only?: boolean;
    can_manage_faculties?: boolean;
  }>(`admin/modules.php?${params.toString()}`);
}

export async function getAdminUser(userId: number) {
  const response = await request<{ rows?: Array<Record<string, string | number | boolean | null>> }>(`admin/modules.php?module=users&id=${encodeURIComponent(String(userId))}`);
  return response.rows?.[0] ?? null;
}

export type FacultyLogbookSection = { title: string; fields: Array<{ key: string; label: string }> };

export function getAdminFacultyLogbookTemplate() {
  return request<{ faculty_name: string; sections: FacultyLogbookSection[] }>('admin/logbook_template.php');
}

export function saveAdminFacultyLogbookTemplate(sections: FacultyLogbookSection[]) {
  return request<{ message: string; sections: FacultyLogbookSection[] }>('admin/logbook_template.php', {
    method: 'POST',
    body: JSON.stringify({ sections }),
  });
}

export type AdminContactMessage = {
  contact_message_id: number;
  sender_email: string;
  message: string;
  is_read: number;
  created_at: string;
  has_sent_reply?: number;
};

export type AdminContactReply = {
  contact_reply_id: number;
  admin_user_id: number;
  admin_email: string | null;
  reply_body: string;
  email_status: 'pending' | 'sent' | 'failed';
  created_at: string;
};

export function getAdminContactMessages(id?: number) {
  return request<{
    messages: AdminContactMessage[];
    unread_count: number;
    selected_message: (AdminContactMessage & { is_read: number }) | null;
    replies: AdminContactReply[];
  }>(`admin/contact_messages.php${id ? `?id=${encodeURIComponent(String(id))}` : ''}`);
}

export function replyToAdminContactMessage(data: { contact_message_id: number; reply?: string; action: 'reply' | 'retry_reply'; reply_id?: number }) {
  return request<{ message: string; email_status: 'sent' | 'failed' }>('admin/contact_messages.php', {
    method: 'POST',
    body: JSON.stringify(data),
  });
}

export function getStudentOpportunities(search = '') {
  return request<{ opportunities: Array<Record<string, string | number | boolean | null>>; has_active_internship: boolean }>(`student/opportunities.php${search ? `?search=${encodeURIComponent(search)}` : ''}`);
}

export function toggleSavedStudentOpportunity(opportunityId: number) {
  return request<{ saved: boolean; message: string }>('student/opportunities.php', {
    method: 'POST',
    body: JSON.stringify({ opportunity_id: opportunityId }),
  });
}

export function getStudentLogbooks() {
  return request<{ internships: Array<Record<string, string | number>>; drafts: Array<Record<string, string | number | object>> }>('student/logbooks.php');
}

export function saveStudentLogbookDraft(draft: { internship_id: number; week_number: number; record_date: string; payload: Record<string, unknown> }) {
  return request<{ message: string }>('student/logbooks.php', { method: 'POST', body: JSON.stringify(draft) });
}

export function getStudentAttendance() {
  return request<{ summary: Record<string, number>; records: Array<Record<string, string | number | null>>; requests: Array<Record<string, string | number | null>> }>('student/attendance.php');
}

export function submitStudentAttendanceRequest(requestData: { attendance_date: string; request_type: 'time_correction' | 'excused'; request_note: string; check_in_time?: string; check_out_time?: string }) {
  return request<{ message: string }>('student/attendance.php', { method: 'POST', body: JSON.stringify(requestData) });
}

export function getStudentSupport() {
  type StudentSupportReply = { reply_body: string; created_at: string; admin_name: string | null };
  return request<{
    requests: Record<string, string | number | null | StudentSupportReply[]>[];
    faqs: { question: string; answer: string }[];
  }>('student/support.php');
}

export function submitStudentSupport(requestData: { subject: string; category: string; message: string }) {
  return request<{ message: string }>('student/support.php', { method: 'POST', body: JSON.stringify(requestData) });
}

export function getStudentPortfolio() {
  return request<{ student: Record<string, string | number | null>; entries: Array<Record<string, string | number | null>>; internships: Array<Record<string, string | number | null>>; completed_count: number }>('student/portfolio.php');
}

export function addStudentPortfolioEntry(entry: { entry_type: 'achievement' | 'project' | 'skill' | 'certificate' | 'reflection'; title: string; description: string; occurred_on?: string }) {
  return request<{ message: string }>('student/portfolio.php', { method: 'POST', body: JSON.stringify(entry) });
}

export function getStudentApplications() {
  return request<{ applications: Array<Record<string, string | number | null>> }>('student/applications.php');
}

export function getStudentReports() {
  return request<{ reports: Array<Record<string, string | number | null>>; internships: Array<Record<string, string | number>> }>('student/reports.php');
}

export function submitStudentReport(report: { internship_id: number; title: string; report_type: string }, file: { uri: string; name: string; mimeType?: string | null }) {
  return request<{ message: string }>('student/reports.php', { method: 'POST' }, {
    uri: file.uri,
    fieldName: 'report_file',
    mimeType: getUploadMimeType(file.name, file.mimeType),
    parameters: {
      internship_id: String(report.internship_id),
      title: report.title,
      report_type: report.report_type,
    },
  });
}

export function applyForOpportunity(form: FormData) {
  return request<{ message: string }>('student/apply.php', { method: 'POST', body: form });
}

export function getStudentProfile() {
  return request<{ profile: Record<string, string | number | null>; faculties: Array<{ faculty_id: number; faculty_name: string }> }>('student/profile.php');
}

export function getUploadedAssetUrl(folder: string, filename: string) {
  const siteBaseUrl = getApiBaseUrl().replace(/\/api\/?$/, '');
  return `${siteBaseUrl}/public/uploads/${encodeURIComponent(folder)}/${encodeURIComponent(filename)}`;
}

export function updateStudentProfile(profile: Record<string, string | number>) {
  return request<{ message: string }>('student/profile.php', { method: 'POST', body: JSON.stringify(profile) });
}

export function uploadStudentResume(file: { uri: string; name: string; type: string }) {
  return request<{ message: string; resume_path: string }>('student/profile.php', { method: 'POST' }, {
    uri: file.uri,
    fieldName: 'resume',
    mimeType: getUploadMimeType(file.name, file.type),
    parameters: {},
  });
}

export function uploadStudentProfilePhoto(file: { uri: string; name: string; type: string }) {
  return request<{ message: string; profile_photo: string }>('student/profile.php', { method: 'POST' }, {
    uri: file.uri,
    fieldName: 'profile_photo',
    mimeType: getUploadMimeType(file.name, file.type),
    parameters: {},
  });
}

export function removeStudentProfilePhoto() {
  return request<{ message: string }>('student/profile.php', { method: 'POST', body: JSON.stringify({ action: 'delete_profile_photo' }) });
}

export function getStudentEvaluation() {
  return request<{ evaluation: Record<string, string | number | null> | null }>('student/evaluation.php');
}

export function getNotifications(filter: 'all' | 'unread' = 'all') {
  return request<{ notifications: Array<Record<string, string | number | null>>; unread_count: number }>(`notifications.php?filter=${filter}`);
}

export function markNotificationsRead(notificationId?: number) {
  return request<{ message: string }>('notifications.php', {
    method: 'POST',
    body: JSON.stringify(notificationId ? { notification_id: notificationId } : { mark_all_read: true }),
  });
}

export function deleteNotification(notificationId: number) {
  return request<{ message: string }>('notifications.php', {
    method: 'POST',
    body: JSON.stringify({ action: 'delete', notification_id: notificationId }),
  });
}

export function deleteAllNotifications() {
  return request<{ message: string; count: number }>('notifications.php', {
    method: 'POST',
    body: JSON.stringify({ action: 'delete_all' }),
  });
}

export function getStudentInternships() {
  return request<{ internships: Array<Record<string, string | number | null>> }>('student/internships.php');
}

export function getStudentPlacements() {
  return request<{
    placements: Record<string, string | number | null>[];
    pending: boolean;
    current_academic_year: string;
    scheduled_period: { start_date: string; end_date: string } | null;
    can_submit_placement: boolean;
  }>('student/placements.php');
}

export function submitStudentPlacement(form: FormData) {
  return request<{ message: string }>('student/placements.php', { method: 'POST', body: form });
}

export function performAdminLogoAction(action: 'upload_logo' | 'delete_logo', file?: { uri: string; name: string; type: string }) {
  if (action === 'delete_logo') return request<{ message: string }>('admin/modules.php', { method: 'POST', body: JSON.stringify({ action }) });
  if (!file) throw new Error('Choose a logo image first.');
  return request<{ message: string }>('admin/modules.php', { method: 'POST' }, {
    uri: file.uri,
    fileName: file.name,
    fieldName: 'site_logo',
    mimeType: getUploadMimeType(file.name, file.type),
    parameters: { action },
  });
}

export function updateAdminProfile(fullName: string) {
  return request<{ message: string }>('admin/modules.php', { method: 'POST', body: JSON.stringify({ action: 'update_profile', full_name: fullName }) });
}

export function uploadAdminProfilePhoto(file: { uri: string; name: string; type: string }) {
  return request<{ message: string; profile_photo: string }>('admin/modules.php', { method: 'POST' }, {
    uri: file.uri,
    fileName: file.name,
    fieldName: 'profile_photo',
    mimeType: getUploadMimeType(file.name, file.type),
    parameters: { action: 'upload_profile_photo' },
  });
}

export function removeAdminProfilePhoto() {
  return request<{ message: string }>('admin/modules.php', { method: 'POST', body: JSON.stringify({ action: 'delete_profile_photo' }) });
}

export function getEmployerDashboard() {
  return request<{
    employer: { company_name: string; contact_name: string; email: string; status: string };
    stats: Record<string, number>;
    pending_applications: Array<Record<string, string | number>>;
    students: Array<Record<string, string | number>>;
  }>('employer/dashboard.php');
}

export function getSupervisorDashboard() {
  return request<{
    is_faculty_admin: boolean;
    attendance_summary: {
      available: boolean;
      present_today: number;
      absent_today: number;
      needs_review: number;
      average_attendance: number;
    } | null;
    supervisor: {
      full_name: string;
      title: string | null;
      email: string;
      department: string | null;
      faculty_name: string | null;
      profile_photo: string | null;
    };
    stats: { active_assignments: number; pending_periods: number; done_periods: number };
    assignments: Array<{
      assignment_id: number;
      internship_id: number;
      assignment_status: string;
      internship_title: string;
      start_date: string;
      end_date: string;
      internship_status: string;
      student_name: string;
      student_number: string;
      course: string;
      company_name: string;
      periods: SupervisorPeriod[];
    }>;
  }>('supervisor/dashboard.php');
}

export type SupervisorPeriod = {
  period_id: number;
  period_number: number;
  period_label: string;
  start_date: string;
  expected_end_date: string;
  status: 'pending' | 'done' | 'inactive';
  is_expired: boolean;
  has_started: boolean;
  completed_at: string | null;
  supervisor_comment: string | null;
};

export type SupervisorAssignment = {
  assignment_id: number;
  assignment_status: string;
  assigned_at: string;
  assignment_notes: string | null;
  internship_id: number;
  internship_title: string;
  internship_start: string;
  internship_end: string;
  internship_location: string | null;
  academic_year: string | null;
  internship_status: string;
  student_id: number;
  student_name: string;
  student_number: string;
  registration_number: string | null;
  course: string | null;
  student_phone: string | null;
  student_email: string | null;
  company_name: string;
  industry: string | null;
  faculty_name: string | null;
  pending_periods?: number;
  done_periods?: number;
  periods: SupervisorPeriod[];
};

export function getSupervisorStudents(filter = 'all', search = '') {
  const query = new URLSearchParams({ filter });
  if (search) query.set('search', search);
  return request<{
    assignments: SupervisorAssignment[];
    counts: { assignments: number; pending_periods: number; done_periods: number };
  }>(`supervisor/my_students.php?${query.toString()}`);
}

export function getSupervisorStudent(internshipId: number) {
  return request<{ student: SupervisorAssignment & {
    internship_description: string | null;
    workplace_supervisor_name: string | null;
    workplace_supervisor_email: string | null;
    resume_path: string | null;
    contact_name: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    company_website: string | null;
    company_address: string | null;
    history: Array<{ action: string; note: string | null; created_at: string; actor_email: string | null }>;
  } }>(`supervisor/student.php?internship_id=${encodeURIComponent(String(internshipId))}`);
}

export type SupervisorEvaluationResponse = {
  assignment: {
    internship_id: number;
    student_id: number;
    student_name: string;
    student_number: string;
    registration_number: string | null;
    course: string | null;
    faculty_name: string | null;
    company_name: string;
    internship_title: string;
    location: string | null;
  };
  supervisor: { full_name: string; phone: string | null };
  supervision_number: 1 | 2;
  supervision_label: string;
  form_template_id: number | null;
  form: EvaluationFormTemplate;
  evaluation: {
    evaluation_id: number;
    status: 'draft' | 'pending' | 'approved' | 'rejected';
    review_reason: string | null;
    general_remarks: string | null;
    responses: Record<string, { score: string; remark: string }>;
  } | null;
  can_submit: boolean;
};

export function getSupervisorEvaluation(internshipId: number, supervisionNumber: 1 | 2) {
  return request<SupervisorEvaluationResponse>(
    `supervisor/evaluation.php?internship_id=${encodeURIComponent(String(internshipId))}&supervision_number=${supervisionNumber}`,
  );
}

export function submitSupervisorEvaluation(data: {
  internship_id: number;
  supervision_number: 1 | 2;
  form_template_id: number | null;
  scores: Record<string, number>;
  remarks: Record<string, string>;
  general_remarks: string;
}) {
  return request<{ message: string; evaluation_id: number; status: string }>('supervisor/evaluation.php', {
    method: 'POST',
    body: JSON.stringify(data),
  });
}

export function getSupervisorPeriod(periodId: number) {
  return request<{ period: SupervisorPeriod & {
    internship_id: number;
    student_name: string;
    student_number: string;
    course: string | null;
    company_name: string;
    internship_title: string;
    internship_start: string;
    internship_end: string;
    internship_location: string | null;
    assignment_status: string;
  } }>(`supervisor/confirm.php?period_id=${encodeURIComponent(String(periodId))}`);
}

export function updateSupervisorPeriod(periodId: number, action: 'confirm' | 'reopen', comment = '') {
  return request<{ message: string }>('supervisor/confirm.php', {
    method: 'POST',
    body: JSON.stringify({ period_id: periodId, action, supervisor_comment: comment }),
  });
}

export function getSupervisorProfile() {
  return request<{
    profile: {
      full_name: string;
      title: string | null;
      email: string;
      phone: string | null;
      staff_id: string | null;
      department: string | null;
      status: string;
      faculty_name: string | null;
      login_email: string | null;
      account_status: string | null;
      account_created_at: string | null;
      profile_photo: string | null;
    };
    stats: { active_assignments: number; pending_periods: number; done_periods: number };
  }>('supervisor/profile.php');
}

export function uploadSupervisorProfilePhoto(file: { uri: string; name: string; type: string; file?: Blob }) {
  if (Platform.OS === 'web' && file.file) {
    const body = new FormData();
    body.append('profile_photo', file.file, file.name);
    return request<{ message: string; profile_photo: string }>('supervisor/profile.php', { method: 'POST', body });
  }
  return request<{ message: string; profile_photo: string }>('supervisor/profile.php', { method: 'POST' }, {
    uri: file.uri,
    fieldName: 'profile_photo',
    mimeType: getUploadMimeType(file.name, file.type),
    parameters: {},
  });
}

export function removeSupervisorProfilePhoto() {
  return request<{ message: string }>('supervisor/profile.php', { method: 'POST', body: JSON.stringify({ action: 'delete_profile_photo' }) });
}

type EmployerFilters = { status?: string; search?: string; page?: number; opportunityId?: number };
type EmployerOpportunityInput = {
  title: string;
  description: string;
  slots_available: number;
  academic_year: string;
  start_date: string;
  end_date: string;
  location: string;
  supervisor_name: string;
  supervisor_email: string;
  status?: 'open' | 'closed';
};
export type EvaluationFormCriterion = {
  id: string;
  label: string;
  description: string;
  max_marks: number;
};
export type EvaluationFormTemplate = {
  title: string;
  instructions: string;
  criteria: EvaluationFormCriterion[];
};
export type AdminEvaluationFormTemplateResponse = {
  form_type: EvaluationFormType;
  form_label: string;
  scope_faculty_id: number;
  published_scope_faculty_id: number;
  form_template_id: number | null;
  version: number;
  template: EvaluationFormTemplate;
  admin_scope: 'main' | 'faculty';
  faculties: Array<{ faculty_id: number; faculty_name: string }>;
};

export function getAdminEvaluationFormTemplate(formType: EvaluationFormType, scopeFacultyId = 0) {
  const query = new URLSearchParams({
    form_type: formType,
    scope_faculty_id: String(scopeFacultyId),
  });
  return request<AdminEvaluationFormTemplateResponse>(`admin/evaluation_form_templates.php?${query.toString()}`);
}

export function publishAdminEvaluationFormTemplate(
  formType: EvaluationFormType,
  scopeFacultyId: number,
  template: EvaluationFormTemplate,
) {
  return request<{
    message: string;
    form_template_id: number;
    version: number;
    template: EvaluationFormTemplate;
  }>('admin/evaluation_form_templates.php', {
    method: 'POST',
    body: JSON.stringify({ form_type: formType, scope_faculty_id: scopeFacultyId, template }),
  });
}
export type EmployerEvaluationHistoryRow = Record<string, unknown> & {
  assessment_form?: EvaluationFormTemplate;
  assessment_scores?: string | null;
  assessment_responses_json?: string | null;
  assessment_total_score?: number | string | null;
};
export type EligibleEmployerInternship = {
  internship_id: number;
  student_id: number;
  student_name: string;
  student_number: string;
  internship_title: string;
  assessment_template_id: number | null;
  assessment_form: EvaluationFormTemplate;
};
type EmployerEvaluationInput = {
  internship_id: number;
  student_id: number;
  evaluation_date: string;
  supervisor_name: string;
  supervisor_signature: string;
  form_template_id: number | null;
  assessment_scores: Record<string, number>;
};

function employerQuery(filters: EmployerFilters) {
  const params = new URLSearchParams();
  if (filters.status) params.set('status', filters.status);
  if (filters.search) params.set('search', filters.search);
  if (filters.page) params.set('page', String(filters.page));
  if (filters.opportunityId) params.set('opportunity_id', String(filters.opportunityId));
  const query = params.toString();
  return query ? `?${query}` : '';
}

export function getEmployerApplications(filters: EmployerFilters = {}) {
  return request<{
    applications: Array<Record<string, string | number | null>>;
    status_counts: Record<string, number>;
    opportunities: Array<{ opportunity_id: number; title: string }>;
    pagination: { page: number; per_page: number; total: number; total_pages: number };
  }>(`employer/applications.php${employerQuery(filters)}`);
}

export function getEmployerApplication(applicationId: number) {
  return request<{
    application: Record<string, string | number | boolean | null>;
    documents: Array<Record<string, string | number>>;
  }>(`employer/applications.php?id=${encodeURIComponent(String(applicationId))}`);
}

export function reviewEmployerApplication(applicationId: number, action: 'approve' | 'reject', reason = '') {
  return request<{ message: string; internship_id?: number; acceptance_letter_generated?: boolean }>('employer/applications.php', {
    method: 'POST',
    body: JSON.stringify({ application_id: applicationId, action, reason }),
  });
}

export function getEmployerOpportunities(filters: EmployerFilters = {}) {
  return request<{
    opportunities: Array<Record<string, string | number | null>>;
    status_counts: Record<string, number>;
    pagination: { page: number; per_page: number; total: number; total_pages: number };
  }>(`employer/opportunities.php${employerQuery(filters)}`);
}

export function saveEmployerOpportunity(action: 'create' | 'update', data: EmployerOpportunityInput, opportunityId?: number) {
  return request<{ message: string; opportunity_id?: number }>('employer/opportunities.php', {
    method: 'POST',
    body: JSON.stringify({ action, opportunity_id: opportunityId, ...data }),
  });
}

export function setEmployerOpportunityStatus(opportunityId: number, status: 'open' | 'closed') {
  return request<{ message: string }>('employer/opportunities.php', {
    method: 'POST',
    body: JSON.stringify({ action: 'set_status', opportunity_id: opportunityId, status }),
  });
}

export function deleteEmployerOpportunity(opportunityId: number) {
  return request<{ message: string }>('employer/opportunities.php', {
    method: 'POST',
    body: JSON.stringify({ action: 'delete', opportunity_id: opportunityId }),
  });
}

export function getEmployerStudents(filters: EmployerFilters = {}) {
  return request<{
    students: Array<Record<string, string | number | null>>;
    status_counts: Record<string, number>;
    pagination: { page: number; per_page: number; total: number; total_pages: number };
  }>(`employer/my_students.php${employerQuery(filters)}`);
}

export function getEmployerEligibleInternships() {
  return request<{ eligible_internships: EligibleEmployerInternship[] }>('employer/evaluate_student.php');
}

export function submitEmployerEvaluation(data: EmployerEvaluationInput) {
  return request<{ message: string; evaluation_id: number; status: string }>('employer/evaluate_student.php', {
    method: 'POST',
    body: JSON.stringify(data),
  });
}

export function getEmployerEvaluationHistory(filters: EmployerFilters = {}) {
  return request<{
    evaluations: EmployerEvaluationHistoryRow[];
    status_counts: Record<string, number>;
    pagination: { page: number; per_page: number; total: number; total_pages: number };
  }>(`employer/evaluation_history.php${employerQuery(filters)}`);
}