import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Linking, Modal, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { getEmployerApplication, reviewEmployerApplication } from '../lib/api';
import EmployerBackButton from '../components/EmployerBackButton';

const colors = { ink: '#2F3B52', muted: '#6B7789', paper: '#F7F9FC', white: '#FFFFFF', accent: '#4F9A94', accentLight: '#DDEFEA', line: '#E3E9F0', warning: '#E4B75B', danger: '#D08770' };
type Application = Record<string, string | number | boolean | null>;
type Document = Record<string, string | number>;

export default function EmployerApplicationScreen() {
  const params = useLocalSearchParams<{ id?: string | string[] }>();
  const applicationId = Number(Array.isArray(params.id) ? params.id[0] : params.id);
  const [application, setApplication] = useState<Application | null>(null);
  const [documents, setDocuments] = useState<Document[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [reason, setReason] = useState('');
  const [decision, setDecision] = useState<'approve' | 'reject' | null>(null);
  const [success, setSuccess] = useState('');

  useEffect(() => {
    if (!applicationId) { setError('Invalid application.'); setLoading(false); return; }
    getEmployerApplication(applicationId)
      .then((response) => { setApplication(response.application); setDocuments(response.documents); })
      .catch((requestError) => setError(requestError instanceof Error ? requestError.message : 'Unable to load this application.'))
      .finally(() => setLoading(false));
  }, [applicationId]);

  const value = (key: string) => String(application?.[key] ?? '');
  const canDecide = ['submitted', 'under_review'].includes(value('status'));
  const submitDecision = async () => {
    if (!decision) return;
    if (decision === 'reject' && (!reason.trim() || reason.trim().length > 1000)) {
      setError('Enter a rejection reason of up to 1000 characters.');
      return;
    }
    setSaving(true);
    setError('');
    try {
      const response = await reviewEmployerApplication(applicationId, decision, reason.trim());
      setSuccess(response.message);
      setDecision(null);
      setApplication((current) => current ? {
        ...current,
        status: decision === 'approve' ? 'approved' : 'rejected',
        rejection_reason: decision === 'reject' ? reason.trim() : null,
        ...(decision === 'approve' ? { acceptance_letter_generated: Boolean(response.acceptance_letter_generated) } : {}),
      } : current);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Unable to review this application.');
    } finally {
      setSaving(false);
    }
  };

  return <SafeAreaView style={styles.safe}>
    <ScrollView contentContainerStyle={styles.content}>
      <EmployerBackButton label="Applications" fallback="/employer-applications" />
      {loading ? <Text style={styles.empty}>Loading application...</Text> : null}
      {error && !application ? <Text style={styles.error}>{error}</Text> : null}
      {application ? <>
        <Text style={styles.kicker}>APPLICATION REVIEW</Text>
        <Text style={styles.title}>{value('student_name')}</Text>
        <View style={styles.titleMeta}><Text style={styles.subtitle}>{value('student_number')} · {value('course')}</Text><Text style={[styles.badge, value('status') === 'approved' ? styles.approved : value('status') === 'rejected' ? styles.rejected : styles.pending]}>{value('status').replace('_', ' ')}</Text></View>

        <Text style={styles.sectionTitle}>Student</Text>
        <View style={styles.panel}>
          <Detail label="Faculty" value={value('faculty_name')} />
          <Detail label="Registration number" value={value('registration_number')} />
          <Detail label="Email" value={value('student_email')} action={value('student_email') ? () => Linking.openURL(`mailto:${value('student_email')}`) : undefined} />
          <Detail label="Phone" value={value('student_phone')} action={value('student_phone') ? () => Linking.openURL(`tel:${value('student_phone')}`) : undefined} />
          {value('resume_url') ? <Pressable accessibilityRole="link" onPress={() => Linking.openURL(value('resume_url'))} style={styles.fileLink}><Text style={styles.fileName}>Open profile resume</Text><Text style={styles.fileAction}>Open ›</Text></Pressable> : null}
        </View>

        <Text style={styles.sectionTitle}>Opportunity</Text>
        <View style={styles.panel}>
          <Detail label="Position" value={value('opportunity_title')} />
          <Detail label="Academic year" value={value('academic_year')} />
          <Detail label="Period" value={[value('start_date'), value('end_date')].filter(Boolean).join(' to ')} />
          <Detail label="Location" value={value('location')} />
          <Detail label="Supervisor" value={value('supervisor_name')} />
          <Detail label="Applied" value={value('submitted_at')} />
        </View>

        {value('opportunity_description') ? <>
          <Text style={styles.sectionTitle}>Position details</Text>
          <View style={styles.panel}><Text style={styles.body}>{value('opportunity_description')}</Text></View>
        </> : null}
        {value('cover_note') ? <>
          <Text style={styles.sectionTitle}>Cover note</Text>
          <View style={styles.panel}><Text style={styles.body}>{value('cover_note')}</Text></View>
        </> : null}

        <Text style={styles.sectionTitle}>Attached documents · {documents.length}</Text>
        <View style={styles.panel}>
          {documents.length ? documents.map((document) => <Pressable accessibilityRole="link" key={String(document.document_id)} onPress={() => Linking.openURL(String(document.url))} style={styles.fileLink}>
            <View style={styles.fileCopy}><Text style={styles.fileName}>{String(document.original_name || document.document_type)}</Text><Text style={styles.fileMeta}>{String(document.document_type).replace('_', ' ')} · {String(document.uploaded_at || '')}</Text></View>
            <Text style={styles.fileAction}>Open ›</Text>
          </Pressable>) : <Text style={styles.emptyInline}>No documents were attached.</Text>}
        </View>

        {value('rejection_reason') ? <><Text style={styles.sectionTitle}>Decision note</Text><View style={styles.panel}><Text style={styles.body}>{value('rejection_reason')}</Text></View></> : null}
        {success ? <View style={styles.successPanel}><Text style={styles.successText}>{success}</Text>{value('status') === 'approved' && application?.acceptance_letter_generated === false ? <Text style={styles.meta}>The acceptance letter could not be generated automatically.</Text> : null}</View> : null}
        {error ? <Text style={styles.error}>{error}</Text> : null}

        {canDecide ? <View style={styles.decisionRow}>
          <Pressable accessibilityRole="button" onPress={() => { setReason(''); setDecision('reject'); }} style={styles.rejectButton}><Text style={styles.rejectText}>Reject</Text></Pressable>
          <Pressable accessibilityRole="button" onPress={() => setDecision('approve')} style={styles.approveButton}><Text style={styles.approveText}>Approve application</Text></Pressable>
        </View> : null}
        {canDecide && !application.can_approve ? <Text style={styles.warning}>The opportunity is missing placement details required to approve this application. Update the opportunity first.</Text> : null}
      </> : null}
    </ScrollView>

    <Modal animationType="fade" onRequestClose={() => setDecision(null)} transparent visible={decision !== null}>
      <View style={styles.modalScrim}><View style={styles.modalPanel}>
        <Text style={styles.modalTitle}>{decision === 'approve' ? 'Approve application?' : 'Reject application?'}</Text>
        <Text style={styles.modalCopy}>{decision === 'approve' ? 'This creates the internship, notifies the student, and prepares an acceptance letter.' : 'The student will see this reason.'}</Text>
        {decision === 'reject' ? <TextInput accessibilityLabel="Rejection reason" maxLength={1000} multiline onChangeText={setReason} placeholder="Enter the reason for your decision" placeholderTextColor="#94A3B8" style={styles.reasonInput} textAlignVertical="top" value={reason} /> : null}
        <View style={styles.modalActions}>
          <Pressable accessibilityRole="button" disabled={saving} onPress={() => setDecision(null)} style={styles.cancelButton}><Text style={styles.cancelText}>Cancel</Text></Pressable>
          <Pressable accessibilityRole="button" disabled={saving || (decision === 'approve' && !application?.can_approve)} onPress={submitDecision} style={[styles.confirmButton, decision === 'reject' && styles.confirmReject, (saving || (decision === 'approve' && !application?.can_approve)) && styles.disabled]}><Text style={styles.confirmText}>{saving ? 'Saving...' : decision === 'approve' ? 'Approve' : 'Reject'}</Text></Pressable>
        </View>
      </View></View>
    </Modal>
  </SafeAreaView>;
}

function Detail({ label, value, action }: { label: string; value: string; action?: () => void }) {
  if (!value) return null;
  const content = <><Text style={styles.detailLabel}>{label}</Text><Text style={[styles.detailValue, action && styles.linkValue]}>{value}</Text></>;
  return action ? <Pressable accessibilityRole="link" onPress={action} style={styles.detailRow}>{content}</Pressable> : <View style={styles.detailRow}>{content}</View>;
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.paper, flex: 1 },
  content: { padding: 18, paddingBottom: 40 },
  back: { color: colors.accent, fontSize: 13, fontWeight: '700', marginBottom: 20 },
  kicker: { color: colors.accent, fontSize: 10, fontWeight: '800', letterSpacing: 1.2 },
  title: { color: colors.ink, fontSize: 23, fontWeight: '800', marginTop: 7 },
  titleMeta: { alignItems: 'center', flexDirection: 'row', justifyContent: 'space-between', marginTop: 5 },
  subtitle: { color: colors.muted, flex: 1, fontSize: 12 },
  badge: { borderRadius: 5, fontSize: 9, fontWeight: '800', overflow: 'hidden', paddingHorizontal: 7, paddingVertical: 5, textTransform: 'capitalize' },
  approved: { backgroundColor: '#E4F1E9', color: '#4B816A' },
  rejected: { backgroundColor: '#F9E8E4', color: '#A85D4E' },
  pending: { backgroundColor: '#FBF1D8', color: '#96701F' },
  sectionTitle: { color: colors.ink, fontSize: 15, fontWeight: '800', marginBottom: 8, marginTop: 20 },
  panel: { backgroundColor: colors.white, borderColor: colors.line, borderRadius: 8, borderWidth: 1, paddingHorizontal: 13, paddingVertical: 4 },
  detailRow: { borderBottomColor: colors.line, borderBottomWidth: 1, paddingVertical: 10 },
  detailLabel: { color: colors.muted, fontSize: 10, fontWeight: '600' },
  detailValue: { color: colors.ink, fontSize: 12, marginTop: 3 },
  linkValue: { color: colors.accent, fontWeight: '700' },
  body: { color: colors.ink, fontSize: 12, lineHeight: 19, paddingVertical: 10 },
  fileLink: { alignItems: 'center', borderBottomColor: colors.line, borderBottomWidth: 1, flexDirection: 'row', justifyContent: 'space-between', minHeight: 52, paddingVertical: 8 },
  fileCopy: { flex: 1, paddingRight: 8 },
  fileName: { color: colors.ink, fontSize: 12, fontWeight: '700' },
  fileMeta: { color: colors.muted, fontSize: 10, marginTop: 4, textTransform: 'capitalize' },
  fileAction: { color: colors.accent, fontSize: 11, fontWeight: '800' },
  empty: { color: colors.muted, fontSize: 12, marginTop: 18 },
  emptyInline: { color: colors.muted, fontSize: 11, paddingVertical: 12 },
  decisionRow: { flexDirection: 'row', gap: 8, marginTop: 19 },
  rejectButton: { alignItems: 'center', borderColor: colors.danger, borderRadius: 7, borderWidth: 1, flex: 1, paddingVertical: 13 },
  rejectText: { color: colors.danger, fontSize: 12, fontWeight: '800' },
  approveButton: { alignItems: 'center', backgroundColor: colors.accent, borderRadius: 7, flex: 1.5, paddingVertical: 13 },
  approveText: { color: colors.white, fontSize: 12, fontWeight: '800' },
  warning: { color: '#96701F', fontSize: 11, lineHeight: 17, marginTop: 10 },
  error: { color: colors.danger, fontSize: 12, marginTop: 12 },
  successPanel: { backgroundColor: colors.accentLight, borderRadius: 7, marginTop: 14, padding: 12 },
  successText: { color: '#36736D', fontSize: 12, fontWeight: '700' },
  meta: { color: colors.muted, fontSize: 10, marginTop: 6 },
  modalScrim: { alignItems: 'center', backgroundColor: 'rgba(23, 35, 46, 0.48)', flex: 1, justifyContent: 'center', padding: 20 },
  modalPanel: { backgroundColor: colors.white, borderRadius: 8, maxWidth: 460, padding: 18, width: '100%' },
  modalTitle: { color: colors.ink, fontSize: 17, fontWeight: '800' },
  modalCopy: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 7 },
  reasonInput: { backgroundColor: colors.paper, borderColor: colors.line, borderRadius: 7, borderWidth: 1, color: colors.ink, fontSize: 12, height: 110, marginTop: 14, padding: 11 },
  modalActions: { flexDirection: 'row', gap: 8, justifyContent: 'flex-end', marginTop: 16 },
  cancelButton: { borderColor: colors.line, borderRadius: 6, borderWidth: 1, paddingHorizontal: 14, paddingVertical: 10 },
  cancelText: { color: colors.muted, fontSize: 11, fontWeight: '700' },
  confirmButton: { backgroundColor: colors.accent, borderRadius: 6, paddingHorizontal: 16, paddingVertical: 10 },
  confirmReject: { backgroundColor: colors.danger },
  confirmText: { color: colors.white, fontSize: 11, fontWeight: '800' },
  disabled: { opacity: 0.5 },
});