import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { deleteEmployerOpportunity, getEmployerOpportunities, saveEmployerOpportunity, setEmployerOpportunityStatus } from '../lib/api';
import EmployerBackButton from '../components/EmployerBackButton';
import { isValidEmail } from '../lib/validation';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#4F9A94', accentLight: '#DDEFEA', line: '#E3E9F0', warning: '#E4B75B', danger: '#D08770' };
type Opportunity = Record<string, string | number | null>;
type FormValues = { title: string; description: string; slots_available: string; academic_year: string; start_date: string; end_date: string; location: string; supervisor_name: string; supervisor_email: string; status: 'open' | 'closed' };

function emptyForm(): FormValues {
  const year = new Date().getFullYear();
  return { title: '', description: '', slots_available: '1', academic_year: `${year}/${year + 1}`, start_date: '', end_date: '', location: '', supervisor_name: '', supervisor_email: '', status: 'open' };
}

export default function EmployerOpportunitiesScreen() {
  const [opportunities, setOpportunities] = useState<Opportunity[]>([]);
  const [counts, setCounts] = useState({ open: 0, closed: 0 });
  const [status, setStatus] = useState('');
  const [searchText, setSearchText] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState({ page: 1, total_pages: 1, total: 0 });
  const [form, setForm] = useState<FormValues | null>(null);
  const [editing, setEditing] = useState<Opportunity | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Opportunity | null>(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const load = useCallback(() => {
    setLoading(true);
    setError('');
    getEmployerOpportunities({ status, search, page })
      .then((response) => { setOpportunities(response.opportunities); setCounts({ open: response.status_counts.open || 0, closed: response.status_counts.closed || 0 }); setPagination(response.pagination); })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load opportunities.'))
      .finally(() => setLoading(false));
  }, [status, search, page]);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  const openCreate = () => { setEditing(null); setForm(emptyForm()); setNotice(''); setError(''); };
  const openEdit = (opportunity: Opportunity) => {
    setEditing(opportunity);
    setForm({
      title: String(opportunity.title || ''), description: String(opportunity.description || ''),
      slots_available: String(opportunity.slots_available || 1), academic_year: String(opportunity.academic_year || ''),
      start_date: String(opportunity.start_date || ''), end_date: String(opportunity.end_date || ''),
      location: String(opportunity.location || ''), supervisor_name: String(opportunity.supervisor_name || ''),
      supervisor_email: String(opportunity.supervisor_email || ''), status: opportunity.status === 'closed' ? 'closed' : 'open',
    });
    setNotice(''); setError('');
  };

  const updateField = <K extends keyof FormValues>(key: K, value: FormValues[K]) => setForm((current) => current ? { ...current, [key]: value } : current);
  const submitForm = async () => {
    if (!form) return;
    if (!isValidEmail(form.supervisor_email)) {
      setError('Enter a valid supervisor email address.');
      return;
    }
    setSaving(true); setError(''); setNotice('');
    try {
      const response = await saveEmployerOpportunity(editing ? 'update' : 'create', {
        ...form,
        slots_available: Number(form.slots_available),
      }, editing ? Number(editing.opportunity_id) : undefined);
      setForm(null); setEditing(null); setNotice(response.message); load();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to save this opportunity.');
    } finally { setSaving(false); }
  };

  const changeStatus = async (opportunity: Opportunity) => {
    const nextStatus = opportunity.status === 'open' ? 'closed' : 'open';
    setError(''); setNotice('');
    try {
      const response = await setEmployerOpportunityStatus(Number(opportunity.opportunity_id), nextStatus);
      setNotice(response.message); load();
    } catch (requestError) { setError(requestError instanceof Error ? requestError.message : 'Unable to update opportunity status.'); }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setSaving(true); setError('');
    try {
      const response = await deleteEmployerOpportunity(Number(deleteTarget.opportunity_id));
      setDeleteTarget(null); setNotice(response.message); load();
    } catch (requestError) { setDeleteTarget(null); setError(requestError instanceof Error ? requestError.message : 'Unable to delete opportunity.'); }
    finally { setSaving(false); }
  };

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <EmployerBackButton />
      <View style={styles.headingRow}><View><Text style={styles.kicker}>HIRING</Text><Text style={styles.title}>Opportunities</Text></View><Pressable accessibilityRole="button" onPress={openCreate} style={styles.createButton}><Text style={styles.createText}>＋ Post</Text></Pressable></View>
      <Text style={styles.subtitle}>{counts.open} open · {counts.closed} closed</Text>
      <View style={styles.searchRow}><TextInput accessibilityLabel="Search opportunities" onChangeText={setSearchText} onSubmitEditing={() => { setSearch(searchText.trim()); setPage(1); }} placeholder="Search title or description" placeholderTextColor="#94A3B8" returnKeyType="search" style={styles.searchInput} value={searchText} /><Pressable accessibilityRole="button" onPress={() => { setSearch(searchText.trim()); setPage(1); }} style={styles.searchButton}><Text style={styles.searchButtonText}>Search</Text></Pressable></View>
      <View style={styles.statusRow}>{[['', 'All'], ['open', 'Open'], ['closed', 'Closed']].map(([key, label]) => <Pressable accessibilityRole="button" key={key} onPress={() => { setStatus(key); setPage(1); }} style={[styles.statusFilter, status === key && styles.statusSelected]}><Text style={[styles.statusFilterText, status === key && styles.statusSelectedText]}>{label}</Text></Pressable>)}</View>
      {notice ? <Text style={styles.notice}>{notice}</Text> : null}
      {error ? <Text style={styles.error}>{error}</Text> : null}
      {loading ? <Text style={styles.empty}>Loading opportunities...</Text> : null}
      {!loading && opportunities.length === 0 ? <Text style={styles.empty}>No opportunities found. Post an opportunity to start receiving applications.</Text> : null}

      {opportunities.map((opportunity) => {
        const isOpen = opportunity.status === 'open';
        const slotsLeft = Math.max(0, Number(opportunity.slots_available || 0) - Number(opportunity.assigned_count || 0));
        return <View key={String(opportunity.opportunity_id)} style={styles.opportunity}>
          <View style={styles.opportunityTop}><Text style={[styles.statusBadge, isOpen ? styles.openBadge : styles.closedBadge]}>{isOpen ? 'Open' : 'Closed'}</Text><Text style={styles.applicationCount}>{Number(opportunity.application_count || 0)} applications</Text></View>
          <Text style={styles.opportunityTitle}>{String(opportunity.title || '')}</Text>
          <Text style={styles.description} numberOfLines={3}>{String(opportunity.description || '')}</Text>
          <View style={styles.metadata}><Text style={styles.meta}>{String(opportunity.academic_year || '')}</Text><Text style={styles.meta}>{slotsLeft} of {String(opportunity.slots_available || 0)} slots left</Text></View>
          <Text style={styles.meta}>{String(opportunity.start_date || '')} to {String(opportunity.end_date || '')} · {String(opportunity.location || '')}</Text>
          {Number(opportunity.pending_count || 0) > 0 ? <Text style={styles.pending}>{Number(opportunity.pending_count)} awaiting review</Text> : null}
          <View style={styles.actionRow}>
            <Pressable accessibilityRole="button" onPress={() => router.push({ pathname: '/employer-applications', params: { opportunityId: String(opportunity.opportunity_id) } })} style={styles.secondaryAction}><Text style={styles.secondaryText}>Applications</Text></Pressable>
            <Pressable accessibilityRole="button" onPress={() => openEdit(opportunity)} style={styles.secondaryAction}><Text style={styles.secondaryText}>Edit</Text></Pressable>
            <Pressable accessibilityRole="button" onPress={() => changeStatus(opportunity)} style={styles.secondaryAction}><Text style={styles.secondaryText}>{isOpen ? 'Close' : 'Reopen'}</Text></Pressable>
            <Pressable accessibilityRole="button" onPress={() => setDeleteTarget(opportunity)} style={styles.deleteAction}><Text style={styles.deleteText}>Delete</Text></Pressable>
          </View>
        </View>;
      })}
      {!loading && pagination.total_pages > 1 ? <View style={styles.pagination}><Pressable accessibilityRole="button" disabled={page <= 1} onPress={() => setPage((current) => Math.max(1, current - 1))} style={[styles.pageButton, page <= 1 && styles.disabled]}><Text style={styles.pageText}>Previous</Text></Pressable><Text style={styles.pageInfo}>Page {page} of {pagination.total_pages}</Text><Pressable accessibilityRole="button" disabled={page >= pagination.total_pages} onPress={() => setPage((current) => Math.min(pagination.total_pages, current + 1))} style={[styles.pageButton, page >= pagination.total_pages && styles.disabled]}><Text style={styles.pageText}>Next</Text></Pressable></View> : null}
    </ScrollView>

    <Modal animationType="slide" onRequestClose={() => { if (!saving) setForm(null); }} transparent visible={form !== null}>
      <View style={styles.modalScrim}><KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={styles.modalKeyboard}><View style={styles.formModal}>
        <View style={styles.modalHeading}><Text style={styles.modalTitle}>{editing ? 'Edit opportunity' : 'Post opportunity'}</Text><Pressable accessibilityRole="button" disabled={saving} onPress={() => setForm(null)}><Text style={styles.closeModal}>Close</Text></Pressable></View>
        <ScrollView contentContainerStyle={styles.formContent} keyboardShouldPersistTaps="handled">
          <FormField label="Position title" value={form?.title || ''} onChangeText={(value) => updateField('title', value)} />
          <FormField label="Description" multiline value={form?.description || ''} onChangeText={(value) => updateField('description', value)} />
          <View style={styles.formPair}><View style={styles.formHalf}><FormField keyboardType="number-pad" label="Slots available" value={form?.slots_available || ''} onChangeText={(value) => updateField('slots_available', value)} /></View><View style={styles.formHalf}><FormField label="Academic year" placeholder="2026/2027" value={form?.academic_year || ''} onChangeText={(value) => updateField('academic_year', value)} /></View></View>
          <View style={styles.formPair}><View style={styles.formHalf}><FormField label="Start date (YYYY-MM-DD)" placeholder="2026-08-01" value={form?.start_date || ''} onChangeText={(value) => updateField('start_date', value)} /></View><View style={styles.formHalf}><FormField label="End date (YYYY-MM-DD)" placeholder="2027-05-31" value={form?.end_date || ''} onChangeText={(value) => updateField('end_date', value)} /></View></View>
          <FormField label="Location" value={form?.location || ''} onChangeText={(value) => updateField('location', value)} />
          <FormField label="Supervisor name" value={form?.supervisor_name || ''} onChangeText={(value) => updateField('supervisor_name', value)} />
          <FormField autoCapitalize="none" keyboardType="email-address" label="Supervisor email" value={form?.supervisor_email || ''} onChangeText={(value) => updateField('supervisor_email', value)} />
          {editing ? <View><Text style={styles.fieldLabel}>Status</Text><View style={styles.formStatusRow}>{(['open', 'closed'] as const).map((item) => <Pressable accessibilityRole="button" key={item} onPress={() => updateField('status', item)} style={[styles.formStatus, form?.status === item && styles.formStatusSelected]}><Text style={[styles.formStatusText, form?.status === item && styles.formStatusTextSelected]}>{item === 'open' ? 'Open' : 'Closed'}</Text></Pressable>)}</View></View> : null}
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Pressable accessibilityRole="button" disabled={saving} onPress={submitForm} style={[styles.saveButton, saving && styles.disabled]}><Text style={styles.saveText}>{saving ? 'Saving...' : editing ? 'Save changes' : 'Post opportunity'}</Text></Pressable>
        </ScrollView>
      </View></KeyboardAvoidingView></View>
    </Modal>

    <Modal animationType="fade" onRequestClose={() => setDeleteTarget(null)} transparent visible={deleteTarget !== null}>
      <View style={styles.modalScrim}><View style={styles.deleteModal}><Text style={styles.modalTitle}>Delete opportunity?</Text><Text style={styles.modalCopy}>{String(deleteTarget?.title || '')} can only be deleted if it has no applications or assignments. Otherwise, close it to preserve its history.</Text><View style={styles.modalActions}><Pressable accessibilityRole="button" onPress={() => setDeleteTarget(null)} style={styles.secondaryAction}><Text style={styles.secondaryText}>Cancel</Text></Pressable><Pressable accessibilityRole="button" disabled={saving} onPress={confirmDelete} style={[styles.deleteConfirm, saving && styles.disabled]}><Text style={styles.saveText}>{saving ? 'Deleting...' : 'Delete'}</Text></Pressable></View>{error ? <Text style={styles.error}>{error}</Text> : null}</View></View>
    </Modal>
  </SafeAreaView>;
}

function FormField({ label, value, onChangeText, placeholder, keyboardType, autoCapitalize, multiline }: { label: string; value: string; onChangeText: (value: string) => void; placeholder?: string; keyboardType?: 'default' | 'number-pad' | 'email-address'; autoCapitalize?: 'none' | 'sentences'; multiline?: boolean }) {
  return <View style={styles.formField}><Text style={styles.fieldLabel}>{label}</Text><TextInput autoCapitalize={autoCapitalize} keyboardType={keyboardType} maxLength={keyboardType === 'email-address' ? 254 : undefined} multiline={multiline} onChangeText={onChangeText} placeholder={placeholder} placeholderTextColor="#94A3B8" style={[styles.formInput, multiline && styles.multilineInput]} textAlignVertical={multiline ? 'top' : 'center'} value={value} /></View>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 }, content: { padding: 18, paddingBottom: 36 }, back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 },
  headingRow: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' }, kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 }, title: { color: colors.ink, fontSize: 25, fontWeight: '800', marginTop: 6 }, subtitle: { color: colors.muted, fontSize: 11, marginTop: 6 },
  createButton: { backgroundColor: colors.accent, borderRadius: 7, paddingHorizontal: 13, paddingVertical: 10 }, createText: { color: colors.white, fontSize: 11, fontWeight: '800' },
  searchRow: { flexDirection: 'row', gap: 8, marginTop: 16 }, searchInput: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, flex: 1, fontSize: 12, minHeight: 43, paddingHorizontal: 11 }, searchButton: { alignItems: 'center', backgroundColor: colors.ink, borderRadius: 7, justifyContent: 'center', paddingHorizontal: 13 }, searchButtonText: { color: colors.white, fontSize: 11, fontWeight: '700' },
  statusRow: { flexDirection: 'row', gap: 7, marginTop: 12 }, statusFilter: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 13, paddingVertical: 8 }, statusSelected: { backgroundColor: colors.ink, borderColor: colors.ink }, statusFilterText: { color: colors.muted, fontSize: 10, fontWeight: '700' }, statusSelectedText: { color: colors.white },
  opportunity: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, marginTop: 11, padding: 13 }, opportunityTop: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between' }, statusBadge: { borderRadius: 5, fontSize: 9, fontWeight: '800', overflow: 'hidden', paddingHorizontal: 7, paddingVertical: 5 }, openBadge: { backgroundColor: colors.accentLight, color: colors.accent }, closedBadge: { backgroundColor: '#F0F1F3', color: colors.muted }, applicationCount: { color: colors.muted, fontSize: 10 }, opportunityTitle: { color: colors.ink, fontSize: 15, fontWeight: '800', marginTop: 11 }, description: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 6 }, metadata: { flexDirection: 'row', justifyContent: 'space-between', marginTop: 10 }, meta: { color: colors.muted, fontSize: 10, marginTop: 5 }, pending: { color: '#96701F', fontSize: 10, fontWeight: '700', marginTop: 8 },
  actionRow: { borderTopColor: colors.line, borderTopWidth: 1, flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 12, paddingTop: 10 }, secondaryAction: { alignItems: 'center', borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 10, paddingVertical: 8 }, secondaryText: { color: colors.ink, fontSize: 10, fontWeight: '700' }, deleteAction: { alignItems: 'center', borderColor: '#F0D2CB', borderRadius: 6, borderWidth: 1, paddingHorizontal: 10, paddingVertical: 8 }, deleteText: { color: colors.danger, fontSize: 10, fontWeight: '700' },
  empty: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 18 }, error: { color: colors.danger, fontSize: 11, lineHeight: 16, marginTop: 10 }, notice: { color: '#36736D', fontSize: 11, marginTop: 12 },
  modalScrim: { alignItems: 'center', backgroundColor: 'rgba(23, 35, 46, 0.5)', flex: 1, justifyContent: 'center', padding: 12 }, modalKeyboard: { maxHeight: '95%', width: '100%' }, formModal: { backgroundColor: colors.white, borderRadius: 8, maxWidth: 560, overflow: 'hidden', width: '100%' }, modalHeading: { alignItems: 'center', borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', justifyContent: 'space-between', padding: 15 }, modalTitle: { color: colors.ink, fontSize: 16, fontWeight: '800' }, closeModal: { color: colors.accent, fontSize: 11, fontWeight: '700' }, formContent: { padding: 15, paddingBottom: 22 }, formField: { marginBottom: 12 }, fieldLabel: { color: colors.ink, fontSize: 11, fontWeight: '700', marginBottom: 6 }, formInput: { backgroundColor: colors.paper, borderColor: colors.line, borderRadius: 6, borderWidth: 1, color: colors.ink, fontSize: 12, minHeight: 42, paddingHorizontal: 10 }, multilineInput: { minHeight: 100, paddingTop: 10 }, formPair: { flexDirection: 'row', gap: 8 }, formHalf: { flex: 1 }, formStatusRow: { flexDirection: 'row', gap: 7, marginBottom: 12 }, formStatus: { borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 12, paddingVertical: 8 }, formStatusSelected: { backgroundColor: colors.accentLight, borderColor: colors.accent }, formStatusText: { color: colors.muted, fontSize: 10 }, formStatusTextSelected: { color: colors.accent, fontWeight: '800' }, saveButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, marginTop: 10, paddingVertical: 13 }, saveText: { color: colors.white, fontSize: 11, fontWeight: '800' }, disabled: { opacity: 0.55 },
  deleteModal: { backgroundColor: colors.white, borderRadius: 8, maxWidth: 430, padding: 17, width: '100%' }, modalCopy: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 8 }, modalActions: { flexDirection: 'row', gap: 8, justifyContent: 'flex-end', marginTop: 16 }, deleteConfirm: { alignItems: 'center', backgroundColor: colors.danger, borderRadius: 6, justifyContent: 'center', paddingHorizontal: 14, paddingVertical: 8 }, pagination: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginTop: 8 }, pageButton: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 11, paddingVertical: 8 }, pageText: { color: colors.ink, fontSize: 10, fontWeight: '700' }, pageInfo: { color: colors.muted, fontSize: 10 },
});