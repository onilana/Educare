import React, { useEffect, useState } from 'react';
import { AlertCircle, CheckCircle, KeyRound, Save, User as UserIcon, X } from 'lucide-react';
import { apiRequest } from '../api/client';
import { useAuth } from '../context/AuthContext';

interface ProfileSettingsModalProps {
  isOpen: boolean;
  onClose: () => void;
}

export const ProfileSettingsModal: React.FC<ProfileSettingsModalProps> = ({ isOpen, onClose }) => {
  const { user, refreshUser } = useAuth();
  const [activeTab, setActiveTab] = useState<'profile' | 'password'>('profile');

  // Account fields
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');

  // Student profile fields
  const [phone, setPhone] = useState('');
  const [classRollNo, setClassRollNo] = useState('');
  const [dob, setDob] = useState('');
  const [gender, setGender] = useState('');
  const [fatherName, setFatherName] = useState('');
  const [motherName, setMotherName] = useState('');
  const [address, setAddress] = useState('');

  // Teacher / HoD profile fields
  const [designation, setDesignation] = useState('');
  const [qualification, setQualification] = useState('');

  // Password fields
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');

  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [success, setSuccess] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen || !user) return;
    setError(null);
    setSuccess(null);
    setActiveTab('profile');
    setName(user.name || '');
    setEmail(user.email || '');

    const sp = user.student_profile;
    const tp = user.teacher_profile;
    setPhone(sp?.phone || '');
    setClassRollNo(sp?.class_roll_no || '');
    setDob(sp?.date_of_birth || '');
    setGender(sp?.gender || '');
    setFatherName(sp?.father_name || '');
    setMotherName(sp?.mother_name || '');
    setAddress(sp?.address || '');
    setDesignation(tp?.designation || '');
    setQualification(tp?.qualification || '');
    setCurrentPassword('');
    setNewPassword('');
    setConfirmPassword('');
  }, [isOpen, user]);

  if (!isOpen || !user) return null;

  const hasStudentProfile = Boolean(user.student_profile);
  const hasTeacherProfile = Boolean(user.teacher_profile);

  const handleSaveProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setError(null);
    setSuccess(null);

    try {
      await apiRequest('/profile', {
        method: 'PUT',
        body: JSON.stringify({ name, email }),
      });

      if (hasStudentProfile) {
        await apiRequest('/student/profile', {
          method: 'PUT',
          body: JSON.stringify({
            name,
            phone: phone || null,
            class_roll_no: classRollNo || null,
            date_of_birth: dob || null,
            gender: gender || null,
            father_name: fatherName || null,
            mother_name: motherName || null,
            address: address || null,
          }),
        });
      }

      if (hasTeacherProfile) {
        await apiRequest('/teacher/profile', {
          method: 'PUT',
          body: JSON.stringify({
            name,
            department_id: user.teacher_profile?.department_id || null,
            designation: designation || null,
            qualification: qualification || null,
          }),
        });
      }

      await refreshUser();
      setSuccess('Profile updated successfully.');
    } catch (err: any) {
      setError(err.message || 'Failed to update profile.');
    } finally {
      setSaving(false);
    }
  };

  const handleChangePassword = async (e: React.FormEvent) => {
    e.preventDefault();
    if (newPassword !== confirmPassword) {
      setError('New password and confirmation do not match.');
      return;
    }

    setSaving(true);
    setError(null);
    setSuccess(null);

    try {
      await apiRequest('/auth/change-password', {
        method: 'PUT',
        body: JSON.stringify({
          current_password: currentPassword,
          new_password: newPassword,
          new_password_confirmation: confirmPassword,
        }),
      });
      setCurrentPassword('');
      setNewPassword('');
      setConfirmPassword('');
      setSuccess('Password changed successfully.');
    } catch (err: any) {
      setError(err.message || 'Failed to change password.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div
      className="modal-backdrop"
      style={{
        position: 'fixed',
        inset: 0,
        background: 'rgba(15, 23, 42, 0.55)',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        zIndex: 1300,
        padding: '16px',
      }}
      onClick={(e) => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <div
        className="modal-content"
        style={{
          background: '#fff',
          borderRadius: '14px',
          maxWidth: '580px',
          width: '100%',
          padding: '24px',
          boxShadow: '0 25px 50px -12px rgba(0, 0, 0, 0.25)',
          maxHeight: '90vh',
          overflowY: 'auto',
        }}
      >
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', borderBottom: '1px solid #e2e8f0', paddingBottom: '14px', marginBottom: '16px' }}>
          <div>
            <h2 style={{ margin: 0, fontSize: '19px', fontWeight: 700 }}>Profile &amp; Account Settings</h2>
            <p style={{ margin: '2px 0 0', fontSize: '12px', color: '#64748b' }}>
              {user.roles[0]?.label ?? 'Member'} · @{user.username}
            </p>
          </div>
          <button type="button" className="btn-icon" onClick={onClose} aria-label="Close">
            <X size={20} />
          </button>
        </div>

        <div style={{ display: 'flex', gap: '8px', marginBottom: '16px' }}>
          <button
            type="button"
            className={`btn btn-sm ${activeTab === 'profile' ? 'btn-primary' : 'btn-secondary'}`}
            onClick={() => {
              setActiveTab('profile');
              setError(null);
              setSuccess(null);
            }}
          >
            <UserIcon size={14} /> Edit Profile
          </button>
          <button
            type="button"
            className={`btn btn-sm ${activeTab === 'password' ? 'btn-primary' : 'btn-secondary'}`}
            onClick={() => {
              setActiveTab('password');
              setError(null);
              setSuccess(null);
            }}
          >
            <KeyRound size={14} /> Change Password
          </button>
        </div>

        {error && (
          <div className="alert alert-danger" style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '14px' }}>
            <AlertCircle size={16} /> <span>{error}</span>
          </div>
        )}
        {success && (
          <div className="alert alert-success" style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '14px', background: '#ecfdf5', color: '#065f46', padding: '10px 12px', borderRadius: '8px', border: '1px solid #a7f3d0', fontSize: '13px' }}>
            <CheckCircle size={16} /> <span>{success}</span>
          </div>
        )}

        {activeTab === 'profile' ? (
          <form onSubmit={handleSaveProfile} style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px' }}>
              <div className="form-group">
                <label>Full Name</label>
                <input type="text" required value={name} onChange={(e) => setName(e.target.value)} />
              </div>
              <div className="form-group">
                <label>Email Address</label>
                <input type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
              </div>
            </div>

            {hasTeacherProfile && (
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px', borderTop: '1px solid #e2e8f0', paddingTop: '12px' }}>
                <div className="form-group">
                  <label>Designation</label>
                  <input type="text" value={designation} onChange={(e) => setDesignation(e.target.value)} placeholder="e.g. Assistant Professor" />
                </div>
                <div className="form-group">
                  <label>Qualification</label>
                  <input type="text" value={qualification} onChange={(e) => setQualification(e.target.value)} placeholder="e.g. Ph.D. / M.Sc." />
                </div>
              </div>
            )}

            {hasStudentProfile && (
              <div style={{ display: 'flex', flexDirection: 'column', gap: '12px', borderTop: '1px solid var(--border)', paddingTop: '12px' }}>
                <div style={{ background: 'var(--surface-subtle)', padding: '10px 12px', borderRadius: '8px', border: '1px solid var(--border)', fontSize: '12px' }}>
                  <div style={{ fontWeight: 700, textTransform: 'uppercase', color: 'var(--text-muted)', marginBottom: '6px', letterSpacing: '0.04em' }}>
                    Academic Cohort &amp; Enrollment Identifiers (Managed by Admin / HoD)
                  </div>
                  <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '6px' }}>
                    <div><span style={{ color: 'var(--text-muted)' }}>Student ID:</span> <strong>{user.student_profile?.student_id_number || 'N/A'}</strong></div>
                    <div><span style={{ color: 'var(--text-muted)' }}>Semester:</span> <strong>Semester {user.student_profile?.current_semester ?? 1}</strong></div>
                    <div><span style={{ color: 'var(--text-muted)' }}>Programme:</span> <strong>{user.student_profile?.programme_name || 'N/A'}</strong></div>
                    <div><span style={{ color: 'var(--text-muted)' }}>Department:</span> <strong>{user.student_profile?.department_name || 'N/A'}</strong></div>
                    <div><span style={{ color: 'var(--text-muted)' }}>Batch:</span> <strong>{user.student_profile?.batch_name || 'N/A'}</strong></div>
                    <div><span style={{ color: 'var(--text-muted)' }}>Admission:</span> <strong>{user.student_profile?.admission_date || 'N/A'}</strong></div>
                  </div>
                </div>
                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px' }}>
                  <div className="form-group">
                    <label>Date of Birth</label>
                    <input type="date" value={dob} onChange={(e) => setDob(e.target.value)} />
                  </div>
                  <div className="form-group">
                    <label>Gender</label>
                    <select value={gender} onChange={(e) => setGender(e.target.value)}>
                      <option value="">Select...</option>
                      <option value="male">Male</option>
                      <option value="female">Female</option>
                      <option value="other">Other</option>
                    </select>
                  </div>
                </div>
                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px' }}>
                  <div className="form-group">
                    <label>Class Roll No.</label>
                    <input type="text" value={classRollNo} onChange={(e) => setClassRollNo(e.target.value)} placeholder="e.g. CS-2026-042" />
                  </div>
                  <div className="form-group">
                    <label>Phone Number</label>
                    <input type="text" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="e.g. +91 9876543210" />
                  </div>
                </div>
                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px' }}>
                  <div className="form-group">
                    <label>Father's Name</label>
                    <input type="text" value={fatherName} onChange={(e) => setFatherName(e.target.value)} />
                  </div>
                  <div className="form-group">
                    <label>Mother's Name</label>
                    <input type="text" value={motherName} onChange={(e) => setMotherName(e.target.value)} />
                  </div>
                </div>
                <div className="form-group">
                  <label>Permanent / Mailing Address</label>
                  <input type="text" value={address} onChange={(e) => setAddress(e.target.value)} />
                </div>
              </div>
            )}

            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '10px', marginTop: '8px' }}>
              <button type="button" className="btn btn-secondary" onClick={onClose}>
                Close
              </button>
              <button type="submit" className="btn btn-primary" disabled={saving}>
                <Save size={15} /> {saving ? 'Saving...' : 'Save Changes'}
              </button>
            </div>
          </form>
        ) : (
          <form onSubmit={handleChangePassword} style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
            <div className="form-group">
              <label>Current Password</label>
              <input type="password" required value={currentPassword} onChange={(e) => setCurrentPassword(e.target.value)} />
            </div>
            <div className="form-group">
              <label>New Password</label>
              <input type="password" required minLength={8} value={newPassword} onChange={(e) => setNewPassword(e.target.value)} />
            </div>
            <div className="form-group">
              <label>Confirm New Password</label>
              <input type="password" required minLength={8} value={confirmPassword} onChange={(e) => setConfirmPassword(e.target.value)} />
            </div>
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '10px', marginTop: '8px' }}>
              <button type="button" className="btn btn-secondary" onClick={onClose}>
                Close
              </button>
              <button type="submit" className="btn btn-primary" disabled={saving}>
                <KeyRound size={15} /> {saving ? 'Updating...' : 'Update Password'}
              </button>
            </div>
          </form>
        )}
      </div>
    </div>
  );
};
