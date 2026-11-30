import { useEffect, useState } from 'react';
import { Alert, Image, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import * as DocumentPicker from 'expo-document-picker';
import AnalyticsTrendChart, { TrendRow } from '../components/admin/AnalyticsTrendChart';
import { useSiteIdentity } from '../components/SiteIdentityProvider';
import { getAdminDashboard, getAdminModuleOptions, getUploadedAssetUrl, performAdminLogoAction, performAdminModuleAction, removeAdminProfilePhoto, updateAdminEvaluation, uploadAdminProfilePhoto } from '../lib/api';
import { isValidEmail, isValidPhone, normalizePhone } from '../lib/validation';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#3E6291', light: '#E4ECF7', line: '#E3E9F0', warning: '#E4B75B', danger: '#D08770', success: '#4B816A' };
type Module = 'profile' | 'users' | 'employers' | 'faculties' | 'internships' | 'opportunities' | 'placements' | 'evaluations' | 'university_evaluations' | 'marks_register' | 'reports' | 'supervisors' | 'analytics' | 'settings' | 'audit';
type Row = Record<string, string | number | boolean | null>;
const moduleLabels: Record<Module, string> = { profile: 'My profile', users: 'Users', employers: 'Employers', faculties: 'Faculties', internships: 'Internships', opportunities: 'Opportunities', placements: 'Placements', evaluations: 'Employer evaluations', university_evaluations: 'Lecturer evaluations', marks_register: 'Combined marks register', reports: 'Reports', supervisors: 'Supervisors', analytics: 'Analytics', settings: 'Site settings', audit: 'Audit logs' };

export default function AdminModulesScreen() {
  const { refreshSite } = useSiteIdentity();
  const [module, setModule] = useState<Module>('users');
  const [rows, setRows] = useState<Row[]>([]);
  const [stats, setStats] = useState<Record<string, string | number>>({});
  const [monthly, setMonthly] = useState<Row[]>([]);
  const [statusStats, setStatusStats] = useState<Record<string, Row[]>>({});
  const [yearlyData, setYearlyData] = useState<TrendRow[]>([]);
  const [facultyStats, setFacultyStats] = useState<Row[]>([]);
  const [topEmployers, setTopEmployers] = useState<Row[]>([]);
  const [topStudents, setTopStudents] = useState<Row[]>([]);
  const [industryStats, setIndustryStats] = useState<Row[]>([]);
  const [academicYears, setAcademicYears] = useState<Row[]>([]);
  const [availableYears, setAvailableYears] = useState<number[]>([]);
  const [faculties, setFaculties] = useState<Array<{ faculty_id: number; faculty_name: string }>>([]);
  const [analyticsYear, setAnalyticsYear] = useState(new Date().getFullYear());
  const [analyticsFaculty, setAnalyticsFaculty] = useState<number | null>(null);
  const [settings, setSettings] = useState<Row>({});
  const [profile, setProfile] = useState<Row>({});
  const [scope, setScope] = useState('faculty');
  const [readOnly, setReadOnly] = useState(false);
  const [search, setSearch] = useState('');
  const [editRow, setEditRow] = useState<Row | null>(null);
  const [editValue, setEditValue] = useState('');
  const [remarks, setRemarks] = useState('');
  const [evaluationStatus, setEvaluationStatus] = useState('');
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(false);
  const [openActionMenu, setOpenActionMenu] = useState<string | null>(null);

  const load = async (selected: Module = module, term = search, filters: { year?: number; faculty?: number | null; status?: string } = {}) => {
    setLoading(true); setError('');
    try {
      const [data, dashboard] = await Promise.all([getAdminModuleOptions(selected, term, filters), getAdminDashboard()]);
      setRows(data.rows || []); setStats(data.stats || {}); setMonthly(data.monthly || []); setSettings(data.settings || {}); setProfile(data.profile || {});
      setStatusStats(data.status_stats || {}); setYearlyData(data.yearly_data || []);
      setFacultyStats(data.faculty_stats || []); setTopEmployers(data.top_employers || []);
      setTopStudents(data.top_students || []); setIndustryStats(data.industry_stats || []);
      setAcademicYears(data.academic_years || []); setAvailableYears(data.available_years || []);
      setFaculties(data.faculties || []);
      if (data.selected_year) setAnalyticsYear(data.selected_year);
      if (data.selected_faculty !== undefined) setAnalyticsFaculty(data.selected_faculty);
      setReadOnly(Boolean(data.read_only)); setScope(dashboard.admin.admin_scope || 'main');
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to load this admin module.'); }
    finally { setLoading(false); }
  };
  useEffect(() => {
    if (module === 'analytics') load(module, '', { year: analyticsYear, faculty: analyticsFaculty });
    else load(module, '', module === 'university_evaluations' ? { status: evaluationStatus } : {});
  }, [module, analyticsYear, analyticsFaculty, evaluationStatus]);

  const act = async (action: string, data: Record<string, string | number | boolean>) => {
    setError(''); setMessage('');
    const emailFields = Object.entries(data).filter(([field, value]) => field.endsWith('email') && String(value).trim());
    if ((action === 'update_user' && !isValidEmail(String(data.email || ''))) || (action === 'update_employer' && !isValidEmail(String(data.contact_email || ''))) || emailFields.some(([, value]) => !isValidEmail(String(value)))) {
      setError('Enter a valid email address.');
      return;
    }
    const studentPhoneRequired = action === 'update_user' && module === 'users' && editRow?.role === 'student';
    if ((action === 'update_employer' && !isValidPhone(String(data.contact_phone || ''))) || (studentPhoneRequired && !isValidPhone(String(data.phone || ''))) || [data.phone, data.contact_phone].some((value) => String(value || '').trim() && !isValidPhone(String(value)))) {
      setError('Phone number must be exactly 10 digits.');
      return;
    }
    try { const result = await performAdminModuleAction(action, data); setMessage(result.message); setEditRow(null); if (action === 'update_settings' || action === 'reset_settings') await refreshSite(); await load(module, search, module === 'university_evaluations' ? { status: evaluationStatus } : {}); }
    catch (e) { setError(e instanceof Error ? e.message : 'Action failed.'); }
  };
  const reviewEvaluation = async (id: number, action: 'approved' | 'rejected') => {
    try { const result = await updateAdminEvaluation(id, action); setMessage(result.message); await load(); }
    catch (e) { setError(e instanceof Error ? e.message : 'Evaluation review failed.'); }
  };
  const uploadLogo = async () => {
    const selected = await DocumentPicker.getDocumentAsync({ type: ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], copyToCacheDirectory: true });
    if (selected.canceled || !selected.assets[0]) return;
    const image = selected.assets[0];
    try { const result = await performAdminLogoAction('upload_logo', { uri: image.uri, name: image.name, type: image.mimeType || 'image/jpeg' }); await refreshSite(); setMessage(result.message); await load(); }
    catch (e) { setError(e instanceof Error ? e.message : 'Logo upload failed.'); }
  };
  const uploadProfilePhoto = async () => {
    const selected = await DocumentPicker.getDocumentAsync({ type: ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], copyToCacheDirectory: true });
    if (selected.canceled || !selected.assets[0]) return;
    const image = selected.assets[0];
    try { const result = await uploadAdminProfilePhoto({ uri: image.uri, name: image.name, type: image.mimeType || 'image/jpeg' }); setMessage(result.message); await load('profile'); }
    catch (e) { setError(e instanceof Error ? e.message : 'Profile photo upload failed.'); }
  };
  const deleteProfilePhoto = async () => {
    try {
      const result = await removeAdminProfilePhoto();
      setProfile((current) => ({ ...current, profile_photo: null }));
      setMessage(result.message);
    } catch (e) { setError(e instanceof Error ? e.message : 'Profile photo removal failed.'); }
  };
  const modules = (Object.keys(moduleLabels) as Module[]).filter((item) => scope === 'main'
    ? true
    : !['settings', 'audit', 'faculties', 'employers', 'supervisors', 'opportunities'].includes(item));
  const showField = (row: Row) => {
    const candidates = module === 'users' ? ['email', 'student_name', 'student_number', 'student_course', 'company_name', 'role', 'status']
      : module === 'employers' ? ['company_name', 'industry', 'contact_name', 'contact_email', 'user_status']
      : module === 'faculties' ? ['faculty_name', 'student_count']
      : module === 'internships' ? ['student_name', 'student_number', 'title', 'company_name', 'status']
      : module === 'placements' ? ['student_name', 'company_name', 'academic_year', 'status', 'acceptance_letter', 'additional_notes', 'admin_remarks']
      : module === 'opportunities' ? ['title', 'company_name', 'academic_year', 'status']
      : module === 'evaluations' ? ['student_name', 'company_name', 'internship_title', 'overall_score', 'status']
      : module === 'university_evaluations' ? ['student_name', 'student_number', 'registration_number', 'internship_title', 'company_name', 'supervisor_name', 'supervision_number', 'overall_score', 'status', 'score_technical_learning', 'remark_technical_learning', 'score_planning_organising', 'remark_planning_organising', 'score_professionalism', 'remark_professionalism', 'score_communication', 'remark_communication', 'score_motivation_commitment', 'remark_motivation_commitment', 'score_responsiveness_flexibility', 'remark_responsiveness_flexibility', 'score_analysis_judgement', 'remark_analysis_judgement', 'general_remarks', 'review_reason', 'submitted_at']
      : module === 'marks_register' ? ['student_name', 'student_number', 'registration_number', 'internship_title', 'company_name', 'first_supervision_score_out_of_40', 'second_supervision_score_out_of_40', 'employer_score_out_of_40', 'combined_average_out_of_40']
      : module === 'reports' ? ['student_name', 'title', 'internship_title', 'status']
      : module === 'supervisors' ? ['full_name', 'email', 'department', 'faculty_name', 'status']
      : module === 'audit' ? ['action', 'entity_type', 'actor_email', 'details', 'created_at'] : [];
    return candidates.filter((key) => row[key] !== undefined && row[key] !== null).map((key) => `${key.replaceAll('_', ' ')}: ${String(row[key])}`);
  };
  const rowId = (row: Row) => Number(row.user_id || row.employer_id || row.faculty_id || row.internship_id || row.placement_id || row.opportunity_id || row.evaluation_id || row.report_id || row.supervisor_id || row.log_id || 0);

  return <SafeAreaView style={styles.safe}>
    <View style={styles.header}><Pressable onPress={() => router.back()}><Text style={styles.back}>‹</Text></Pressable><View style={styles.headerCopy}><Text style={[styles.kicker, moduleStyles.kicker]}>ADMIN WORKSPACE</Text><Text style={[styles.title, moduleStyles.title]}>All modules</Text></View><Pressable onPress={() => router.push('/admin-manage')} style={styles.add}><Text style={styles.addText}>＋ Create</Text></Pressable></View>
    <ScrollView horizontal showsHorizontalScrollIndicator={false} style={styles.moduleBar} contentContainerStyle={styles.moduleBarContent}>{modules.map((item) => <Pressable key={item} onPress={() => { setModule(item); setSearch(''); setMessage(''); setEditRow(null); }} style={[styles.modulePill, module === item && styles.moduleActive]}><Text style={[styles.moduleText, module === item && styles.moduleTextActive]}>{moduleLabels[item]}</Text></Pressable>)}</ScrollView>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <View style={styles.moduleHeading}><Text style={styles.moduleTitle}>{moduleLabels[module]}</Text><Text style={styles.scope}>{scope === 'main' ? 'Main admin scope' : 'Faculty-scoped access'}</Text></View>
      {['users','employers','internships','opportunities','placements','evaluations','university_evaluations','marks_register','reports','supervisors'].includes(module) ? <View style={styles.searchRow}><TextInput value={search} onChangeText={setSearch} onSubmitEditing={() => load(module, search, module === 'university_evaluations' ? { status: evaluationStatus } : {})} placeholder={`Search ${moduleLabels[module].toLowerCase()}`} placeholderTextColor="#94A3B8" style={styles.search}/><Pressable onPress={() => load(module, search, module === 'university_evaluations' ? { status: evaluationStatus } : {})} style={styles.searchButton}><Text style={styles.searchLabel}>Search</Text></Pressable></View> : null}
      {error ? <Text style={styles.error}>{error}</Text> : null}{message ? <Text style={styles.success}>{message}</Text> : null}{loading ? <Text style={styles.empty}>Loading records...</Text> : null}
      {module === 'internships' ? <Pressable accessibilityRole="button" onPress={() => router.push('/admin-start-internships')} style={{ alignItems: 'center', backgroundColor: colors.light, borderRadius: 7, marginBottom: 10, paddingVertical: 11 }}><Text style={{ color: colors.accent, fontSize: 12, fontWeight: '800' }}>Start all pending internships</Text></Pressable> : null}
      {module === 'university_evaluations' && scope === 'faculty' ? <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={analyticsStyles.filterOptions}>{[['', 'All'], ['pending', 'Pending'], ['approved', 'Approved'], ['rejected', 'Rejected']].map(([value, label]) => <Pressable key={value || 'all'} accessibilityRole="button" onPress={() => setEvaluationStatus(value)} style={[analyticsStyles.filterOption, evaluationStatus === value && analyticsStyles.filterOptionActive]}><Text style={[analyticsStyles.filterOptionText, evaluationStatus === value && analyticsStyles.filterOptionTextActive]}>{label}</Text></Pressable>)}</ScrollView> : null}
      {module === 'placements' || module === 'university_evaluations' ? <View style={styles.panel}><Text style={styles.fieldLabel}>{module === 'placements' ? 'Review remarks (required when rejecting)' : 'Feedback (required when rejecting a lecturer evaluation)'}</Text><TextInput value={remarks} onChangeText={setRemarks} multiline maxLength={3000} style={styles.input} placeholder="Add review notes" placeholderTextColor="#94A3B8"/></View> : null}
      {module === 'analytics' ? <>
        <View style={styles.panel}>
          <Text style={styles.cardTitle}>Analytics filters</Text>
          <Text style={styles.fieldLabel}>Year</Text>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={analyticsStyles.filterOptions}>
            {[...new Set([analyticsYear, ...availableYears])].sort((a, b) => b - a).map((year) => <Pressable key={year} accessibilityRole="button" onPress={() => setAnalyticsYear(year)} style={[analyticsStyles.filterOption, analyticsYear === year && analyticsStyles.filterOptionActive]}><Text style={[analyticsStyles.filterOptionText, analyticsYear === year && analyticsStyles.filterOptionTextActive]}>{year}</Text></Pressable>)}
          </ScrollView>
          {scope === 'main' && faculties.length ? <>
            <Text style={styles.fieldLabel}>Faculty</Text>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={analyticsStyles.filterOptions}>
              <Pressable accessibilityRole="button" onPress={() => setAnalyticsFaculty(null)} style={[analyticsStyles.filterOption, analyticsFaculty === null && analyticsStyles.filterOptionActive]}><Text style={[analyticsStyles.filterOptionText, analyticsFaculty === null && analyticsStyles.filterOptionTextActive]}>All faculties</Text></Pressable>
              {faculties.map((faculty) => <Pressable key={faculty.faculty_id} accessibilityRole="button" onPress={() => setAnalyticsFaculty(faculty.faculty_id)} style={[analyticsStyles.filterOption, analyticsFaculty === faculty.faculty_id && analyticsStyles.filterOptionActive]}><Text style={[analyticsStyles.filterOptionText, analyticsFaculty === faculty.faculty_id && analyticsStyles.filterOptionTextActive]}>{faculty.faculty_name}</Text></Pressable>)}
            </ScrollView>
          </> : <Text style={styles.meta}>Showing your faculty only</Text>}
        </View>
        <View style={styles.statsGrid}>{[
          ['Total Students', stats.total_students], ['Total Employers', stats.total_employers],
          ['Total Internships', stats.total_internships], ['Total Evaluations', stats.total_evaluations],
          ['Total Reports', stats.total_reports],
        ].map(([label, value]) => <View key={String(label)} style={styles.stat}><Text style={styles.statValue}>{Number(value || 0).toLocaleString()}</Text><Text style={styles.statLabel}>{label}</Text></View>)}</View>
        <AnalyticsTrendChart data={yearlyData} year={analyticsYear} />
        <View style={styles.panel}>
          <Text style={styles.cardTitle}>Status breakdown</Text>
          {(['internships', 'evaluations', 'reports'] as const).map((category) => <AnalyticsStatus key={category} title={category} rows={statusStats[category] || []} />)}
        </View>
        {scope === 'main' ? <View style={styles.panel}><Text style={styles.cardTitle}>Faculty breakdown</Text>{facultyStats.length ? <ScrollView horizontal showsHorizontalScrollIndicator><View style={analyticsStyles.table}>
          <View style={[analyticsStyles.tableRow, analyticsStyles.tableHeader]}><Text style={[analyticsStyles.tableCell, analyticsStyles.facultyCell, analyticsStyles.headerText]}>Faculty</Text><Text style={[analyticsStyles.tableCell, analyticsStyles.countCell, analyticsStyles.headerText]}>Students</Text><Text style={[analyticsStyles.tableCell, analyticsStyles.countCell, analyticsStyles.headerText]}>Internships</Text><Text style={[analyticsStyles.tableCell, analyticsStyles.countCell, analyticsStyles.headerText]}>Evaluations</Text><Text style={[analyticsStyles.tableCell, analyticsStyles.scoreCell, analyticsStyles.headerText]}>Avg Score</Text></View>
          {facultyStats.map((row) => <View key={String(row.faculty_name)} style={analyticsStyles.tableRow}><Text style={[analyticsStyles.tableCell, analyticsStyles.facultyCell, analyticsStyles.facultyText]} numberOfLines={2}>{String(row.faculty_name || '')}</Text><Text style={[analyticsStyles.tableCell, analyticsStyles.countCell]}>{Number(row.student_count || 0).toLocaleString()}</Text><Text style={[analyticsStyles.tableCell, analyticsStyles.countCell]}>{Number(row.internship_count || 0).toLocaleString()}</Text><Text style={[analyticsStyles.tableCell, analyticsStyles.countCell]}>{Number(row.evaluation_count || 0).toLocaleString()}</Text><Text style={[analyticsStyles.tableCell, analyticsStyles.scoreCell]}>{row.avg_score ? Number(row.avg_score).toFixed(1) : 'N/A'}</Text></View>)}
        </View></ScrollView> : <Text style={styles.empty}>No faculty data available.</Text>}</View> : null}
        <AnalyticsRanking title="Top employers" rows={topEmployers} primary="company_name" details={(row) => `${Number(row.internship_count || 0)} internships · ${Number(row.student_count || 0)} students${row.avg_score === null ? '' : ` · Avg ${Number(row.avg_score).toFixed(1)}`}`} empty="No employer data available." />
        <AnalyticsRanking title="Top students" rows={topStudents} primary="full_name" details={(row) => `${String(row.course || '')} · ${Number(row.avg_score || 0).toFixed(1)} average · ${Number(row.evaluation_count || 0)} evaluations`} empty="No student data available." />
        <AnalyticsDistribution title="Industry distribution" rows={industryStats} label="industry" empty="No industry data available." />
        <AnalyticsDistribution title="Academic year distribution" rows={academicYears} label="academic_year" empty="No academic year data available." />
      </> : null}
      {module === 'profile' ? <View style={styles.panel}><Text style={styles.cardTitle}>Administrator profile</Text><Text style={styles.meta}>{String(profile.email || '')} · {String(profile.admin_scope || 'main')} admin</Text><View style={{ alignItems: 'center', flexDirection: 'row', gap: 14, marginTop: 12 }}>
        {profile.profile_photo ? <Image source={{ uri: getUploadedAssetUrl('avatars', String(profile.profile_photo)) }} style={{ borderRadius: 42, height: 84, width: 84 }} /> : <View style={{ alignItems: 'center', backgroundColor: colors.light, borderRadius: 42, height: 84, justifyContent: 'center', width: 84 }}><Text style={{ color: colors.accent, fontSize: 28, fontWeight: '800' }}>{String(profile.full_name || profile.email || 'A').charAt(0).toUpperCase()}</Text></View>}
        <View style={{ flex: 1 }}><Text style={styles.fieldLabel}>Profile photo</Text><Text style={styles.meta}>JPG, PNG, GIF or WEBP. Maximum 5 MB.</Text></View>
      </View><Text style={styles.fieldLabel}>Full name</Text><TextInput value={String(profile.full_name || '')} onChangeText={(value) => setProfile((current) => ({ ...current, full_name: value }))} style={styles.input} placeholder="Your name"/><View style={styles.actions}><ActionButton label="Save profile" onPress={() => act('update_profile', { full_name: String(profile.full_name || '') })}/><ActionButton label="Change password" onPress={() => router.push('/change-password')}/><ActionButton label={profile.profile_photo ? 'Replace photo' : 'Upload photo'} onPress={uploadProfilePhoto}/>{profile.profile_photo ? <ActionButton label="Remove photo" danger onPress={deleteProfilePhoto}/> : null}</View></View> : null}
      {module === 'settings' ? <View style={styles.panel}><Text style={styles.cardTitle}>Site identity</Text><Text style={styles.fieldLabel}>Site name</Text><TextInput value={String(settings.site_name || '')} onChangeText={(value) => setSettings((current) => ({ ...current, site_name: value }))} style={styles.input}/><Text style={styles.fieldLabel}>Site motto</Text><TextInput value={String(settings.site_motto || '')} onChangeText={(value) => setSettings((current) => ({ ...current, site_motto: value }))} style={styles.input}/><Text style={styles.meta}>Logo: {String(settings.site_logo_path || 'default')}</Text><View style={styles.actions}><ActionButton label="Save settings" onPress={() => act('update_settings', { site_name: String(settings.site_name || ''), site_motto: String(settings.site_motto || '') })}/><ActionButton label="Upload logo" onPress={uploadLogo}/><ActionButton label="Remove custom logo" danger onPress={() => performAdminLogoAction('delete_logo').then(async (result) => { await refreshSite(); setMessage(result.message); await load(); }).catch((e) => setError(e instanceof Error ? e.message : 'Logo removal failed.'))}/><ActionButton label="Reset defaults" danger onPress={() => act('reset_settings', {})}/></View></View> : null}
      {module === 'faculties' && !readOnly ? <View style={styles.panel}><Text style={styles.cardTitle}>Edit faculty</Text><TextInput value={editValue} onChangeText={setEditValue} placeholder="Select a faculty below" style={styles.input}/>{editRow ? <ActionButton label="Save faculty name" onPress={() => act('update_faculty', { id: rowId(editRow), faculty_name: editValue })}/> : null}</View> : null}
      {module === 'users' && editRow ? <View style={styles.panel}><Text style={styles.cardTitle}>Edit {String(editRow.role)} account</Text><Text style={styles.fieldLabel}>Account email</Text><TextInput value={String(editRow.email || '')} onChangeText={(value) => setEditRow((current) => current ? { ...current, email: value } : current)} keyboardType="email-address" autoCapitalize="none" maxLength={254} style={styles.input}/>{editRow.role === 'student' ? <><Text style={styles.fieldLabel}>Full name</Text><TextInput value={String(editRow.student_name || '')} onChangeText={(value) => setEditRow((current) => current ? { ...current, student_name: value } : current)} style={styles.input}/><Text style={styles.fieldLabel}>Course</Text><TextInput value={String(editRow.student_course || '')} onChangeText={(value) => setEditRow((current) => current ? { ...current, student_course: value } : current)} style={styles.input}/><Text style={styles.fieldLabel}>Phone</Text><TextInput value={String(editRow.student_phone || '')} onChangeText={(value) => setEditRow((current) => current ? { ...current, student_phone: normalizePhone(value) } : current)} keyboardType="phone-pad" maxLength={10} style={styles.input}/></> : null}{editRow.role === 'employer' ? <><Text style={styles.fieldLabel}>Contact name</Text><TextInput value={String(editRow.contact_name || '')} onChangeText={(value) => setEditRow((current) => current ? { ...current, contact_name: value } : current)} style={styles.input}/></> : null}<ActionButton label="Save user details" onPress={() => act('update_user', { id: rowId(editRow), email: String(editRow.email || ''), full_name: String(editRow.student_name || ''), course: String(editRow.student_course || ''), phone: String(editRow.student_phone || ''), faculty_id: Number(editRow.student_faculty_id || editRow.faculty_id || 0), contact_name: String(editRow.contact_name || '') })}/></View> : null}
      {module === 'employers' && editRow ? <View style={styles.panel}><Text style={styles.cardTitle}>Edit employer</Text>{(['company_name','industry','contact_name','contact_email','contact_phone','website','address'] as const).map((field) => <View key={field}><Text style={styles.fieldLabel}>{field.replaceAll('_',' ')}</Text><TextInput value={String(editRow[field] || '')} onChangeText={(value) => setEditRow((current) => current ? { ...current, [field]: field === 'contact_phone' ? normalizePhone(value) : value } : current)} keyboardType={field === 'contact_email' ? 'email-address' : field === 'contact_phone' ? 'phone-pad' : 'default'} autoCapitalize={field === 'contact_email' ? 'none' : 'sentences'} maxLength={field === 'contact_phone' ? 10 : field === 'contact_email' ? 254 : undefined} style={styles.input}/></View>)}<ActionButton label="Save employer" onPress={() => act('update_employer', { id: rowId(editRow), company_name: String(editRow.company_name || ''), industry: String(editRow.industry || ''), contact_name: String(editRow.contact_name || ''), contact_email: String(editRow.contact_email || ''), contact_phone: String(editRow.contact_phone || ''), website: String(editRow.website || ''), address: String(editRow.address || '') })}/></View> : null}
      {module !== 'analytics' && module !== 'settings' && rows.length === 0 && !loading ? <Text style={styles.empty}>No records found.</Text> : null}
      {rows.map((row, index) => {
        const recordKey = `${module}-${rowId(row) || index}`;
        const isMenuOpen = openActionMenu === recordKey;
        return <View key={recordKey} style={[styles.record, isMenuOpen && moduleStyles.recordOpen]}>
          <View style={moduleStyles.recordHeader}>
            <View style={[styles.recordCopy, moduleStyles.recordCopy]}>{showField(row).map((line, lineIndex) => <Text key={lineIndex} style={lineIndex === 0 ? styles.recordTitle : styles.recordMeta}>{line}</Text>)}</View>
            <OverflowMenu
              module={module}
              row={row}
              handlers={{ readOnly, remarks, onAction: act, onEval: reviewEvaluation, onEdit: () => {
                if (module === 'users') router.push({ pathname: '/admin-edit-user', params: { id: String(rowId(row)) } });
                else { setEditRow(row); setEditValue(String(row.faculty_name || '')); }
              } }}
              open={isMenuOpen}
              onToggle={() => setOpenActionMenu(isMenuOpen ? null : recordKey)}
              onAction={() => setOpenActionMenu(null)}
            />
          </View>
        </View>;
      })}
    </ScrollView>
  </SafeAreaView>;
}

type ActionHandlers = { readOnly: boolean; remarks: string; onAction: (action: string, data: Record<string, string | number | boolean>) => void; onEval: (id: number, action: 'approved' | 'rejected') => void; onEdit: () => void };
type ModuleAction = { label: string; danger?: boolean; onPress: () => void };

function getModuleActions(module: Module, row: Row, handlers: ActionHandlers): ModuleAction[] {
  const id = Number(row.user_id || row.employer_id || row.faculty_id || row.internship_id || row.placement_id || row.opportunity_id || row.evaluation_id || row.report_id || row.supervisor_id || 0);
  if (!id) return [];
  if (module === 'users') return [
    { label: 'Edit', onPress: handlers.onEdit },
    { label: row.status === 'active' ? 'Disable' : 'Activate', onPress: () => handlers.onAction('set_user_status', { id, status: row.status === 'active' ? 'disabled' : 'active' }) },
    { label: 'Soft delete', danger: true, onPress: () => handlers.onAction('soft_delete_user', { id }) },
  ];
  if (module === 'employers' && !handlers.readOnly) return [{ label: 'Edit', onPress: handlers.onEdit }];
  if (module === 'faculties' && !handlers.readOnly) return [{ label: 'Edit', onPress: handlers.onEdit }];
  if (module === 'internships' && row.status !== 'completed') return [{ label: row.status === 'pending' ? 'Start' : 'Complete', onPress: () => handlers.onAction('advance_internship', { id, status: row.status === 'pending' ? 'in_progress' : 'completed' }) }];
  if (module === 'opportunities') return [{ label: row.status === 'open' ? 'Close' : 'Reopen', onPress: () => handlers.onAction('set_opportunity_status', { id, status: row.status === 'open' ? 'closed' : 'open' }) }];
  if (module === 'placements' && row.status === 'pending') return [
    { label: 'Approve', onPress: () => handlers.onAction('review_placement', { id, decision: 'approved', remarks: handlers.remarks }) },
    { label: 'Reject', danger: true, onPress: () => handlers.onAction('review_placement', { id, decision: 'rejected', remarks: handlers.remarks }) },
  ];
  if (module === 'evaluations' && row.status === 'pending') return [
    { label: 'Approve', onPress: () => handlers.onEval(id, 'approved') },
    { label: 'Reject', danger: true, onPress: () => handlers.onEval(id, 'rejected') },
  ];
  if (module === 'university_evaluations' && row.status === 'pending' && !handlers.readOnly) return [
    { label: 'Approve', onPress: () => handlers.onAction('review_university_evaluation', { id, decision: 'approved', reason: handlers.remarks }) },
    { label: 'Reject', danger: true, onPress: () => handlers.onAction('review_university_evaluation', { id, decision: 'rejected', reason: handlers.remarks }) },
  ];
  if (module === 'reports' && row.status === 'submitted') return [{ label: 'Mark reviewed', onPress: () => handlers.onAction('mark_report_reviewed', { id, remarks: '' }) }];
  if (module === 'supervisors') return [
    { label: row.status === 'active' ? 'Deactivate' : 'Activate', onPress: () => handlers.onAction('set_supervisor_status', { id, status: row.status === 'active' ? 'inactive' : 'active' }) },
    { label: 'Delete', danger: true, onPress: () => Alert.alert('Permanently delete supervisor?', 'This removes the supervisor account, assignments, supervision periods, and related history. This cannot be undone.', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: () => handlers.onAction('delete_supervisor', { id }) },
    ]) },
  ];
  return [];
}

function OverflowMenu({ module, row, handlers, open, onToggle, onAction }: { module: Module; row: Row; handlers: ActionHandlers; open: boolean; onToggle: () => void; onAction: () => void }) {
  const actions = getModuleActions(module, row, handlers);
  if (actions.length === 0) return null;
  const label = String(row.email || row.company_name || row.student_name || row.title || 'record');

  return <View style={moduleStyles.menuAnchor}>
    <Pressable onPress={onToggle} accessibilityRole="button" accessibilityLabel={`More actions for ${label}`} accessibilityState={{ expanded: open }} style={moduleStyles.menuTrigger}>
      <Text style={moduleStyles.menuDots}>⋮</Text>
    </Pressable>
    {open ? <View style={moduleStyles.menu}>
      {actions.map((action) => <Pressable key={action.label} onPress={() => { onAction(); action.onPress(); }} accessibilityRole="button" style={moduleStyles.menuItem}>
        <Text style={[moduleStyles.menuText, action.danger && moduleStyles.menuDanger]}>{action.label}</Text>
      </Pressable>)}
    </View> : null}
  </View>;
}

function ActionButton({ label, onPress, danger = false }: { label: string; onPress: () => void; danger?: boolean }) { return <Pressable onPress={onPress} style={[styles.actionButton, danger && styles.dangerButton]}><Text style={[styles.actionButtonText, danger && styles.dangerText]}>{label}</Text></Pressable>; }

function AnalyticsStatus({ title, rows }: { title: string; rows: Row[] }) {
  const total = rows.reduce((sum, row) => sum + Number(row.count || 0), 0);
  return <View style={analyticsStyles.statusSection}>
    <Text style={analyticsStyles.statusTitle}>{title}</Text>
    {rows.length ? rows.map((row) => {
      const count = Number(row.count || 0);
      const percentage = total ? Math.round((count / total) * 100) : 0;
      return <View key={String(row.status)} style={analyticsStyles.statusItem}>
        <View style={analyticsStyles.statusLabelRow}><Text style={analyticsStyles.statusLabel}>{String(row.status).replaceAll('_', ' ')}</Text><Text style={analyticsStyles.statusCount}>{count} ({percentage}%)</Text></View>
        <View style={analyticsStyles.track}><View style={[analyticsStyles.fill, analyticsStyles.statusFill, { width: `${percentage}%` }]} /></View>
      </View>;
    }) : <Text style={styles.empty}>No {title} data available.</Text>}
  </View>;
}

function AnalyticsRanking({ title, rows, primary, details, empty }: { title: string; rows: Row[]; primary: string; details: (row: Row) => string; empty: string }) {
  return <View style={styles.panel}>
    <Text style={styles.cardTitle}>{title}</Text>
    {rows.length ? rows.map((row, index) => <View key={`${title}-${index}`} style={analyticsStyles.dataRow}>
      <View style={analyticsStyles.rankingHeader}><Text style={analyticsStyles.rank}>#{index + 1}</Text><Text style={styles.recordTitle}>{String(row[primary] || '')}</Text></View>
      <Text style={styles.recordMeta}>{details(row)}</Text>
    </View>) : <Text style={styles.empty}>{empty}</Text>}
  </View>;
}

function AnalyticsDistribution({ title, rows, label, empty }: { title: string; rows: Row[]; label: string; empty: string }) {
  const maximum = Math.max(1, ...rows.map((row) => Number(row.count || 0)));
  return <View style={styles.panel}>
    <Text style={styles.cardTitle}>{title}</Text>
    {rows.length ? rows.map((row, index) => {
      const count = Number(row.count || 0);
      return <View key={`${String(row[label])}-${index}`} style={analyticsStyles.distributionRow}>
        <Text numberOfLines={1} style={analyticsStyles.distributionLabel}>{String(row[label] || 'Unknown')}</Text>
        <View style={[analyticsStyles.track, analyticsStyles.distributionTrack]}><View style={[analyticsStyles.fill, { width: `${(count / maximum) * 100}%` }]} /></View>
        <Text style={analyticsStyles.distributionCount}>{count}</Text>
      </View>;
    }) : <Text style={styles.empty}>{empty}</Text>}
  </View>;
}

const analyticsStyles = StyleSheet.create({
  filterOptions: { alignItems: 'center', gap: 7, paddingVertical: 5 },
  filterOption: { borderColor: colors.line, borderRadius: 16, borderWidth: 1, minHeight: 34, justifyContent: 'center', paddingHorizontal: 12 },
  filterOptionActive: { backgroundColor: colors.accent, borderColor: colors.accent },
  filterOptionText: { color: colors.muted, fontSize: 11, fontWeight: '700' },
  filterOptionTextActive: { color: colors.white },
  dataRow: { borderTopColor: colors.line, borderTopWidth: 1, paddingVertical: 10 },
  table: { width: 650 },
  tableRow: { alignItems: 'center', borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', minHeight: 44 },
  tableHeader: { backgroundColor: colors.paper, borderTopColor: colors.line, borderTopWidth: 1 },
  tableCell: { color: colors.ink, fontSize: 11, paddingHorizontal: 10, paddingVertical: 10 },
  facultyCell: { width: 210 },
  countCell: { textAlign: 'right', width: 105 },
  scoreCell: { textAlign: 'right', width: 110 },
  headerText: { color: colors.muted, fontSize: 10, fontWeight: '800' },
  facultyText: { fontWeight: '700' },
  track: { backgroundColor: colors.paper, borderRadius: 4, flex: 1, height: 7, overflow: 'hidden' },
  fill: { backgroundColor: colors.accent, borderRadius: 4, height: '100%' },
  statusSection: { borderTopColor: colors.line, borderTopWidth: 1, marginTop: 10, paddingTop: 10 },
  statusTitle: { color: colors.muted, fontSize: 11, fontWeight: '800', marginBottom: 8, textTransform: 'capitalize' },
  statusItem: { marginBottom: 8 },
  statusLabelRow: { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 4 },
  statusLabel: { color: colors.ink, fontSize: 11, textTransform: 'capitalize' },
  statusCount: { color: colors.muted, fontSize: 10 },
  statusFill: { backgroundColor: colors.success },
  rankingHeader: { alignItems: 'center', flexDirection: 'row', gap: 8 },
  rank: { color: colors.accent, fontSize: 11, fontWeight: '800', width: 26 },
  distributionRow: { alignItems: 'center', flexDirection: 'row', gap: 8, marginTop: 10 },
  distributionLabel: { color: colors.ink, fontSize: 10, width: 92 },
  distributionTrack: { height: 8 },
  distributionCount: { color: colors.muted, fontSize: 10, textAlign: 'right', width: 25 },
});

const moduleStyles = StyleSheet.create({
  kicker: { fontSize: 11, letterSpacing: 1.1, lineHeight: 16 },
  title: { fontSize: 22, lineHeight: 28 },
  recordHeader: { alignItems: 'flex-start', flexDirection: 'row', gap: 8 },
  recordCopy: { flex: 1 },
  recordOpen: { elevation: 8, zIndex: 10 },
  menuAnchor: { alignItems: 'flex-end', position: 'relative', zIndex: 20 },
  menuTrigger: { alignItems: 'center', backgroundColor: colors.paper, borderColor: colors.line, borderRadius: 20, borderWidth: 1, height: 38, justifyContent: 'center', width: 38 },
  menuDots: { color: colors.ink, fontSize: 22, fontWeight: '800', lineHeight: 24 },
  menu: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, elevation: 12, minWidth: 150, paddingVertical: 4, position: 'absolute', right: 0, shadowColor: '#17243A', shadowOffset: { width: 0, height: 4 }, shadowOpacity: 0.16, shadowRadius: 12, top: 42, zIndex: 30 },
  menuItem: { justifyContent: 'center', minHeight: 42, paddingHorizontal: 14 },
  menuText: { color: colors.ink, fontSize: 13, fontWeight: '600' },
  menuDanger: { color: colors.danger },
});

const styles = StyleSheet.create({ safe: { flex: 1, backgroundColor: colors.paper }, header: { alignItems: 'center', backgroundColor: colors.white, borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', paddingHorizontal: 15, paddingVertical: 11 }, back: { color: colors.accent, fontSize: 32, marginRight: 9 }, headerCopy: { flex: 1 }, kicker: { color: colors.accent, fontSize: 9, fontWeight: '800', letterSpacing: 1.2 }, title: { color: colors.ink, fontSize: 19, fontWeight: '800', marginTop: 2 }, add: { backgroundColor: colors.light, borderRadius: 7, paddingHorizontal: 11, paddingVertical: 9 }, addText: { color: colors.accent, fontSize: 11, fontWeight: '800' }, moduleBar: { backgroundColor: colors.white, height: 62, flexGrow: 0, flexShrink: 0 }, moduleBarContent: { alignItems: 'center', gap: 8, paddingHorizontal: 12, paddingVertical: 8 }, modulePill: { alignItems: 'center', borderColor: colors.line, borderRadius: 20, borderWidth: 1, justifyContent: 'center', minHeight: 42, paddingHorizontal: 14 }, moduleActive: { backgroundColor: colors.accent, borderColor: colors.accent }, moduleText: { color: colors.muted, fontSize: 12, fontWeight: '700' }, moduleTextActive: { color: colors.white }, content: { padding: 14, paddingBottom: 38 }, moduleHeading: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginBottom: 11 }, moduleTitle: { color: colors.ink, fontSize: 18, fontWeight: '800' }, scope: { color: colors.muted, fontSize: 9 }, searchRow: { flexDirection: 'row', gap: 7, marginBottom: 10 }, search: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, flex: 1, paddingHorizontal: 10, paddingVertical: 9 }, searchButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, justifyContent: 'center', paddingHorizontal: 12 }, searchLabel: { color: colors.white, fontSize: 10, fontWeight: '800' }, error: { color: colors.danger, fontSize: 12, lineHeight: 17, marginVertical: 7 }, success: { backgroundColor: '#E7F2EB', borderRadius: 7, color: colors.success, fontSize: 11, lineHeight: 16, marginVertical: 7, padding: 9 }, empty: { color: colors.muted, fontSize: 12, paddingVertical: 18 }, record: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, marginBottom: 8, padding: 12 }, recordCopy: { gap: 3 }, recordTitle: { color: colors.ink, fontSize: 12, fontWeight: '800', textTransform: 'capitalize' }, recordMeta: { color: colors.muted, fontSize: 10, lineHeight: 15, textTransform: 'capitalize' }, actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 9 }, actionButton: { backgroundColor: colors.light, borderRadius: 6, paddingHorizontal: 10, paddingVertical: 7 }, actionButtonText: { color: colors.accent, fontSize: 9, fontWeight: '800' }, dangerButton: { backgroundColor: '#F8E8E4' }, dangerText: { color: colors.danger }, panel: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginBottom: 10, padding: 13 }, cardTitle: { color: colors.ink, fontSize: 14, fontWeight: '800', marginBottom: 9 }, fieldLabel: { color: colors.muted, fontSize: 10, fontWeight: '700', marginBottom: 4, marginTop: 7, textTransform: 'capitalize' }, input: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, color: colors.ink, paddingHorizontal: 9, paddingVertical: 8 }, meta: { color: colors.muted, fontSize: 10, marginTop: 8 }, statsGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 10 }, stat: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, minWidth: '47%', padding: 11 }, statValue: { color: colors.ink, fontSize: 20, fontWeight: '800' }, statLabel: { color: colors.muted, fontSize: 9, marginTop: 4, textTransform: 'capitalize' }, month: { borderTopColor: colors.line, borderTopWidth: 1, color: colors.muted, fontSize: 10, paddingVertical: 8 } });
