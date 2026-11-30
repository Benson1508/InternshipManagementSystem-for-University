// screens/admin/UserFormScreen.js
import React, { useEffect, useState } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TextInput, TouchableOpacity,
  SafeAreaView, Alert, ActivityIndicator, KeyboardAvoidingView, Platform,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import api from '../../services/api';
import AdminHeader from '../../components/admin/AdminHeader';

const COLORS = {
  admin:    '#D32F2F',
  student:  '#1976D2',
  employer: '#388E3C',
  border:   '#E5E7EB',
  muted:    '#6B7280',
  text:     '#1A1A1A',
  bg:       '#F5F7FA',
};

export default function UserFormScreen({ navigation, route }) {
  const editingId = route.params?.id || null;
  const isEdit = !!editingId;

  const [loading, setLoading] = useState(isEdit);
  const [saving, setSaving]   = useState(false);
  const [faculties, setFaculties] = useState([]);

  // Core fields
  const [email, setEmail]       = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [role, setRole]         = useState(route.params?.presetRole || 'student');
  const [status, setStatus]     = useState('active');
  const [adminScope, setAdminScope] = useState('main');
  const [forcePwdChange, setForcePwdChange] = useState(false);

  // Student fields
  const [fullName, setFullName]             = useState('');
  const [studentNumber, setStudentNumber]   = useState('');
  const [registrationNumber, setRegNumber]  = useState('');
  const [course, setCourse]                 = useState('');
  const [facultyId, setFacultyId]           = useState(null);
  const [phone, setPhone]                   = useState('');

  // Employer fields
  const [companyName, setCompanyName]     = useState('');
  const [industry, setIndustry]           = useState('');
  const [contactName, setContactName]     = useState('');
  const [contactEmail, setContactEmail]   = useState('');
  const [contactPhone, setContactPhone]   = useState('');
  const [website, setWebsite]             = useState('');
  const [address, setAddress]             = useState('');

  // Load faculties once
  useEffect(() => {
    (async () => {
      try {
        const res = await api.get('/admin/faculties_list.php');
        if (res.data.success) setFaculties(res.data.data);
      } catch (e) { /* silent */ }
    })();
  }, []);

  // Load user when editing
  useEffect(() => {
    if (!isEdit) return;
    (async () => {
      try {
        const res = await api.get('/admin/user_get.php', { params: { id: editingId } });
        if (!res.data.success) throw new Error(res.data.message);
        const u = res.data.data;
        setEmail(u.email);
        setRole(u.role);
        setStatus(u.status);
        setAdminScope(u.adminScope || 'main');
        setFacultyId(u.facultyId);
        const p = u.profile || {};
        if (u.role === 'student') {
          setFullName(p.fullName || '');
          setStudentNumber(p.studentNumber || '');
          setRegNumber(p.registrationNumber || '');
          setCourse(p.course || '');
          setFacultyId(p.facultyId || u.facultyId);
          setPhone(p.phone || '');
        } else if (u.role === 'employer') {
          setCompanyName(p.companyName || '');
          setIndustry(p.industry || '');
          setContactName(p.contactName || '');
          setContactEmail(p.contactEmail || '');
          setContactPhone(p.contactPhone || '');
          setWebsite(p.website || '');
          setAddress(p.address || '');
        }
      } catch (e) {
        Alert.alert('Error', e.message || 'Failed to load user');
        navigation.goBack();
      } finally { setLoading(false); }
    })();
  }, [isEdit, editingId]);

  const accent = COLORS[role] || COLORS.admin;

  const handleSave = async () => {
    if (!email.trim()) return Alert.alert('Missing', 'Email is required');
    if (!isEdit && password.length < 6) return Alert.alert('Missing', 'Password (min 6 chars) is required');

    const body = {
      id: isEdit ? editingId : null,
      email: email.trim(),
      role,
      status,
      forcePasswordChange: forcePwdChange,
    };
    if (password) body.password = password;
    if (role === 'admin') {
      body.adminScope = adminScope;
      body.facultyId = adminScope === 'faculty' ? facultyId : null;
    } else if (role === 'student') {
      if (!fullName || !studentNumber || !registrationNumber || !course || !facultyId || !phone) {
        return Alert.alert('Missing', 'All student fields are required');
      }
      body.profile = {
        fullName, studentNumber, registrationNumber, course,
        facultyId, phone,
      };
    } else if (role === 'employer') {
      if (!companyName || !industry || !contactName || !contactEmail || !contactPhone) {
        return Alert.alert('Missing', 'All required employer fields must be filled');
      }
      body.profile = {
        companyName, industry, contactName, contactEmail, contactPhone,
        website, address,
      };
    }

    setSaving(true);
    try {
      const res = await api.post('/admin/user_save.php', body);
      if (res.data.success) {
        Alert.alert('Success', isEdit ? 'User updated' : 'User created', [
          { text: 'OK', onPress: () => navigation.goBack() },
        ]);
      } else {
        Alert.alert('Error', res.data.message || 'Save failed');
      }
    } catch (e) {
      Alert.alert('Error', e.response?.data?.message || 'Network error');
    } finally { setSaving(false); }
  };

  const renderInput = (label, value, setter, opts = {}) => (
    <View style={{ marginBottom: 12 }}>
      <Text style={styles.label}>{label}{opts.required ? ' *' : ''}</Text>
      <View style={opts.secure && styles.passwordInputRow}>
        <TextInput
          style={[styles.input, opts.secure && styles.passwordInput]}
          value={value}
          onChangeText={setter}
          placeholder={opts.placeholder}
          placeholderTextColor={COLORS.muted}
          keyboardType={opts.keyboardType}
          autoCapitalize={opts.autoCapitalize || 'sentences'}
          secureTextEntry={opts.secure && !showPassword}
          multiline={opts.multiline}
          editable={!saving}
        />
        {opts.secure && <TouchableOpacity
          accessibilityLabel={showPassword ? 'Hide password' : 'Show password'}
          accessibilityRole="button"
          onPress={() => setShowPassword((visible) => !visible)}
          style={styles.passwordToggle}
        >
          <Ionicons name={showPassword ? 'eye-off-outline' : 'eye-outline'} size={20} color={COLORS.muted} />
        </TouchableOpacity>}
      </View>
    </View>
  );

  const renderChips = (label, options, value, onChange, keyProp = 'id', labelProp = 'name') => (
    <View style={{ marginBottom: 12 }}>
      <Text style={styles.label}>{label}</Text>
      <View style={styles.chipRow}>
        {options.map((o) => {
          const isActive = o[keyProp] === value;
          return (
            <TouchableOpacity
              key={String(o[keyProp])}
              style={[styles.chip, isActive && { backgroundColor: accent, borderColor: accent }]}
              onPress={() => onChange(o[keyProp])}
              disabled={saving}
            >
              <Text style={[styles.chipText, isActive && { color: '#fff' }]}>{o[labelProp]}</Text>
            </TouchableOpacity>
          );
        })}
      </View>
    </View>
  );

  if (loading) {
    return (
      <SafeAreaView style={styles.container}>
        <AdminHeader title={isEdit ? 'Edit User' : 'Add User'} onBack={() => navigation.goBack()} />
        <View style={styles.center}><ActivityIndicator size="large" color={accent} /></View>
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.container}>
      <AdminHeader
        title={isEdit ? 'Edit User' : 'Add User'}
        subtitle={isEdit ? email : `New ${role}`}
        onBack={() => navigation.goBack()}
      />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">

          {/* Role selector — disabled on edit */}
          {!isEdit && renderChips('Role', [
            { id: 'student',  name: 'Student' },
            { id: 'employer', name: 'Employer' },
            { id: 'admin',    name: 'Admin' },
          ], role, setRole)}

          {/* Core */}
          <Text style={styles.sectionTitle}>Account</Text>
          {renderInput('Email', email, setEmail, { required: true, keyboardType: 'email-address', autoCapitalize: 'none', placeholder: 'user@example.com' })}
          {renderInput(
            isEdit ? 'New Password (leave blank to keep)' : 'Password',
            password, setPassword,
            { required: !isEdit, secure: true, autoCapitalize: 'none', placeholder: isEdit ? '••••••' : 'min 6 characters' }
          )}
          {renderChips('Status', [
            { id: 'active',   name: 'Active' },
            { id: 'disabled', name: 'Disabled' },
          ], status, setStatus)}

          <TouchableOpacity
            style={styles.checkRow}
            onPress={() => setForcePwdChange(!forcePwdChange)}
          >
            <Ionicons
              name={forcePwdChange ? 'checkbox' : 'square-outline'}
              size={20} color={forcePwdChange ? accent : COLORS.muted}
            />
            <Text style={styles.checkLabel}>Force password change on first login</Text>
          </TouchableOpacity>

          {/* Student fields */}
          {role === 'student' && (
            <>
              <Text style={styles.sectionTitle}>Student Details</Text>
              {renderInput('Full Name', fullName, setFullName, { required: true })}
              {renderInput('Student Number', studentNumber, setStudentNumber, { required: true, autoCapitalize: 'characters', placeholder: 'STU1234' })}
              {renderInput('Registration Number', registrationNumber, setRegNumber, { required: true, autoCapitalize: 'characters', placeholder: 'REG/2026/001' })}
              {renderInput('Course', course, setCourse, { required: true, placeholder: 'General ICT' })}
              {renderInput('Phone', phone, setPhone, { required: true, keyboardType: 'phone-pad' })}
              {faculties.length > 0 && renderChips('Faculty', faculties, facultyId, setFacultyId)}
            </>
          )}

          {/* Employer fields */}
          {role === 'employer' && (
            <>
              <Text style={styles.sectionTitle}>Company Details</Text>
              {renderInput('Company Name', companyName, setCompanyName, { required: true })}
              {renderInput('Industry', industry, setIndustry, { required: true, placeholder: 'e.g. IT, Finance' })}
              {renderInput('Contact Name', contactName, setContactName, { required: true })}
              {renderInput('Contact Email', contactEmail, setContactEmail, { required: true, keyboardType: 'email-address', autoCapitalize: 'none' })}
              {renderInput('Contact Phone', contactPhone, setContactPhone, { required: true, keyboardType: 'phone-pad' })}
              {renderInput('Website', website, setWebsite, { autoCapitalize: 'none', placeholder: 'optional' })}
              {renderInput('Address', address, setAddress, { multiline: true, placeholder: 'optional' })}
            </>
          )}

          {/* Admin fields */}
          {role === 'admin' && (
            <>
              <Text style={styles.sectionTitle}>Admin Settings</Text>
              {renderChips('Scope', [
                { id: 'main',    name: 'Main Admin' },
                { id: 'faculty', name: 'Faculty Admin' },
              ], adminScope, setAdminScope)}
              {adminScope === 'faculty' && faculties.length > 0 && renderChips('Faculty', faculties, facultyId, setFacultyId)}
            </>
          )}

          {/* Save */}
          <TouchableOpacity
            style={[styles.saveBtn, { backgroundColor: accent }, saving && { opacity: 0.7 }]}
            onPress={handleSave}
            disabled={saving}
            activeOpacity={0.85}
          >
            {saving ? (
              <ActivityIndicator color="#fff" />
            ) : (
              <>
                <Ionicons name={isEdit ? 'save-outline' : 'add-circle-outline'} size={20} color="#fff" />
                <Text style={styles.saveText}>{isEdit ? 'Save Changes' : 'Create User'}</Text>
              </>
            )}
          </TouchableOpacity>

          <View style={{ height: 40 }} />
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: COLORS.bg },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  scroll: { padding: 16 },
  sectionTitle: {
    fontSize: 13, fontWeight: '800', color: '#888',
    textTransform: 'uppercase', letterSpacing: 0.6,
    marginTop: 12, marginBottom: 8,
  },
  label: { fontSize: 13, fontWeight: '600', color: COLORS.text, marginBottom: 6, marginLeft: 2 },
  input: {
    backgroundColor: '#fff', borderRadius: 10, paddingHorizontal: 14,
    paddingVertical: 12, fontSize: 15, color: COLORS.text,
    borderWidth: 1, borderColor: COLORS.border, minHeight: 48,
  },
  passwordInputRow: {
    flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff',
    borderRadius: 10, borderWidth: 1, borderColor: COLORS.border,
  },
  passwordInput: { flex: 1, borderWidth: 0, backgroundColor: 'transparent' },
  passwordToggle: { paddingHorizontal: 12, paddingVertical: 10 },
  chipRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    paddingHorizontal: 14, paddingVertical: 9, borderRadius: 20,
    borderWidth: 1, borderColor: COLORS.border, backgroundColor: '#fff',
  },
  chipText: { fontSize: 13, fontWeight: '600', color: COLORS.text },
  checkRow: { flexDirection: 'row', alignItems: 'center', gap: 8, marginVertical: 10 },
  checkLabel: { fontSize: 13, color: COLORS.text },
  saveBtn: {
    flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8,
    paddingVertical: 15, borderRadius: 12, marginTop: 20,
  },
  saveText: { color: '#fff', fontSize: 16, fontWeight: '700' },
});