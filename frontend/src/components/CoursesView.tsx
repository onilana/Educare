import React, { useEffect, useState } from 'react';
import {
  BookOpen,
  CheckCircle,
  Edit2,
  FileText,
  GraduationCap,
  Layers,
  Plus,
  RefreshCw,
  Search,
  Trash2,
  Upload,
  UserCheck,
  Users,
  Video,
  X
} from 'lucide-react';
import { apiRequest, ApiError } from '../api/client';
import type { Course, CourseMaterial } from '../types/course';
import type { Department, Programme, AcademicSession } from '../types/academic';
import { useAuth } from '../context/AuthContext';

interface CoursesViewProps {
  onOpenLogin: () => void;
  onOpenLearning: (courseId: string) => void;
}

export const CoursesView: React.FC<CoursesViewProps> = ({ onOpenLogin, onOpenLearning }) => {
  const { user, hasPermission, hasRole } = useAuth();
  const isInstitutionAdmin = hasRole(['super_admin', 'college_admin']);
  const canCreateCourse = hasPermission('courses.create') || hasRole(['teacher', 'asst_hod', 'hod', 'super_admin']);

  const [courses, setCourses] = useState<Course[]>([]);
  const [departments, setDepartments] = useState<Department[]>([]);
  const [programmes, setProgrammes] = useState<Programme[]>([]);
  const [currentSession, setCurrentSession] = useState<AcademicSession | null>(null);

  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [searchTerm, setSearchTerm] = useState('');
  const [deptFilter, setDeptFilter] = useState('');
  const [viewFilter, setViewFilter] = useState<'all' | 'my'>('all');

  // Course Details modal
  const [selectedCourse, setSelectedCourse] = useState<Course | null>(null);

  // New Course modal
  const [isCreateOpen, setIsCreateOpen] = useState(false);
  const [newDeptId, setNewDeptId] = useState('');
  const [newProgId, setNewProgId] = useState('');
  const [newCode, setNewCode] = useState('');
  const [newTitle, setNewTitle] = useState('');
  const [newCredits, setNewCredits] = useState(3);
  const [newLevel, setNewLevel] = useState('Undergraduate');
  const [newSemester, setNewSemester] = useState(1);
  const [newStatus, setNewStatus] = useState<'draft' | 'published'>('published');
  const [newDesc, setNewDesc] = useState('');
  const [newSyllabus, setNewSyllabus] = useState('');
  const [newVideoUrl, setNewVideoUrl] = useState('');
  const [newMaterials, setNewMaterials] = useState<CourseMaterial[]>([]);
  const [uploadingMedia, setUploadingMedia] = useState(false);

  // Edit Course modal
  const [editingCourse, setEditingCourse] = useState<Course | null>(null);
  const [editDeptId, setEditDeptId] = useState('');
  const [editProgId, setEditProgId] = useState('');
  const [editCode, setEditCode] = useState('');
  const [editTitle, setEditTitle] = useState('');
  const [editCredits, setEditCredits] = useState(3);
  const [editLevel, setEditLevel] = useState('Undergraduate');
  const [editSemester, setEditSemester] = useState(1);
  const [editStatus, setEditStatus] = useState<'draft' | 'published' | 'archived'>('published');
  const [editDesc, setEditDesc] = useState('');
  const [editSyllabus, setEditSyllabus] = useState('');
  const [editVideoUrl, setEditVideoUrl] = useState('');
  const [editMaterials, setEditMaterials] = useState<CourseMaterial[]>([]);

  useEffect(() => {
    if (!isCreateOpen && !editingCourse && !selectedCourse) return;

    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    return () => {
      document.body.style.overflow = previousOverflow;
    };
  }, [isCreateOpen, editingCourse, selectedCourse]);

  const detectMaterialType = (ext: string): CourseMaterial['type'] => {
    const e = ext.toLowerCase();
    if (e === 'pdf') return 'pdf';
    if (e === 'doc' || e === 'docx') return 'docx';
    if (e === 'xls' || e === 'xlsx' || e === 'csv') return 'excel';
    if (['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'].includes(e)) return 'image';
    if (['mp4', 'webm', 'mov', 'ogg'].includes(e)) return 'video';
    return 'pdf';
  };

  const getVideoEmbedInfo = (rawUrl: string): { kind: 'iframe' | 'video'; src: string } | null => {
    const url = rawUrl.trim();
    if (!url) return null;
    // YouTube
    const ytMatch = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/);
    if (ytMatch) {
      return { kind: 'iframe', src: `https://www.youtube.com/embed/${ytMatch[1]}` };
    }
    // Vimeo
    const vimeoMatch = url.match(/vimeo\.com\/(?:video\/)?(\d+)/);
    if (vimeoMatch) {
      return { kind: 'iframe', src: `https://player.vimeo.com/video/${vimeoMatch[1]}` };
    }
    // Loom
    const loomMatch = url.match(/loom\.com\/share\/([A-Za-z0-9]+)/);
    if (loomMatch) {
      return { kind: 'iframe', src: `https://www.loom.com/embed/${loomMatch[1]}` };
    }
    // Direct video file or uploaded video
    return { kind: 'video', src: url };
  };

  const handleUploadCourseFiles = async (files: FileList | null, mode: 'create' | 'edit') => {
    if (!files || files.length === 0) return;
    setUploadingMedia(true);
    try {
      const uploaded: CourseMaterial[] = [];
      for (const file of Array.from(files)) {
        const formData = new FormData();
        formData.append('file', file);
        const res = await apiRequest<{
          attachment_path: string;
          attachment_url: string;
          attachment_name: string;
          extension: string;
        }>('/lessons/upload-attachment', {
          method: 'POST',
          body: formData,
        });
        const ext = res.extension || file.name.split('.').pop() || '';
        uploaded.push({
          title: res.attachment_name || file.name,
          type: detectMaterialType(ext),
          url: res.attachment_path,
          name: res.attachment_name || file.name,
          extension: ext,
        });
      }
      if (mode === 'create') {
        setNewMaterials((prev) => [...prev, ...uploaded]);
      } else {
        setEditMaterials((prev) => [...prev, ...uploaded]);
      }
    } catch (err) {
      alert(err instanceof Error ? err.message : 'Failed to upload course attachment');
    } finally {
      setUploadingMedia(false);
    }
  };

  const fetchCourses = async () => {
    setLoading(true);
    setError(null);
    try {
      const queryParams = new URLSearchParams();
      if (viewFilter === 'my') {
        queryParams.set('my_courses', '1');
      }
      if (deptFilter) {
        queryParams.set('department_id', deptFilter);
      }

      const queryString = queryParams.toString() ? `?${queryParams.toString()}` : '';
      const [coursesRes, deptRes, progRes, sessRes] = await Promise.all([
        apiRequest<{ courses: Course[] }>(`/courses${queryString}`),
        apiRequest<{ departments: Department[] }>('/academic/departments'),
        apiRequest<{ programmes: Programme[] }>('/academic/programmes'),
        apiRequest<{ sessions: AcademicSession[] }>('/academic/sessions'),
      ]);

      setCourses(coursesRes.courses);
      setDepartments(deptRes.departments);
      setProgrammes(progRes.programmes);
      const activeSess = sessRes.sessions.find((s) => s.is_current) ?? sessRes.sessions[0] ?? null;
      setCurrentSession(activeSess);

      if (deptRes.departments.length > 0 && !newDeptId) {
        const assignedDept = deptRes.departments[0];
        setNewDeptId(assignedDept.id);
        if (!isInstitutionAdmin) {
          const assignedProgId = assignedDept.programme_id || progRes.programmes[0]?.id || '';
          if (assignedProgId && !newProgId) {
            setNewProgId(assignedProgId);
          }
        }
      }
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
      } else {
        setError('Failed to load courses.');
      }
    } finally {
      setLoading(false);
    }
  };

  const getDepartmentsForProgramme = (progId: string): Department[] => {
    if (!progId) return departments;
    const prog = programmes.find((p) => p.id === progId);
    return departments.filter((d) => d.programme_id === progId || d.id === prog?.department_id);
  };

  useEffect(() => {
    fetchCourses();
  }, [viewFilter, deptFilter]);

  const handleEnroll = async (courseId: string) => {
    if (!user) {
      onOpenLogin();
      return;
    }

    if (!currentSession) {
      alert('No active academic session found for enrolment.');
      return;
    }

    try {
      await apiRequest(`/courses/${courseId}/enroll`, {
        method: 'POST',
        body: JSON.stringify({
          academic_session_id: currentSession.id,
        }),
      });
      await fetchCourses();
    } catch (err) {
      alert(err instanceof Error ? err.message : 'Error enrolling in course');
    }
  };

  const handleCreateCourse = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/courses', {
        method: 'POST',
        body: JSON.stringify({
          department_id: newDeptId,
          programme_id: newProgId || undefined,
          code: newCode,
          title: newTitle,
          credits: newCredits,
          level: newLevel,
          semester_number: newSemester,
          status: newStatus,
          description: newDesc,
          syllabus: newSyllabus,
          video_url: newVideoUrl.trim() || null,
          materials: newMaterials,
        }),
      });

      setIsCreateOpen(false);
      setNewCode('');
      setNewTitle('');
      setNewDesc('');
      setNewSyllabus('');
      setNewVideoUrl('');
      setNewMaterials([]);
      await fetchCourses();
    } catch (err) {
      alert(err instanceof Error ? err.message : 'Error creating course');
    }
  };

  const handleOpenEdit = (c: Course) => {
    setEditingCourse(c);
    setEditDeptId(c.department_id);
    setEditProgId(c.programme_id || '');
    setEditCode(c.code);
    setEditTitle(c.title);
    setEditCredits(c.credits);
    setEditLevel(c.level || 'Undergraduate');
    setEditSemester(c.semester_number || 1);
    setEditStatus(c.status);
    setEditDesc(c.description || '');
    setEditSyllabus(c.syllabus || '');
    setEditVideoUrl(c.video_url || '');
    setEditMaterials(c.materials || []);
  };

  const handleUpdateCourse = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingCourse) return;
    try {
      const res = await apiRequest<{ message: string; course: Course }>(`/courses/${editingCourse.id}`, {
        method: 'PUT',
        body: JSON.stringify({
          department_id: editDeptId,
          programme_id: editProgId || undefined,
          code: editCode,
          title: editTitle,
          credits: editCredits,
          level: editLevel,
          semester_number: editSemester,
          status: editStatus,
          description: editDesc,
          syllabus: editSyllabus,
          video_url: editVideoUrl.trim() || null,
          materials: editMaterials,
        }),
      });

      const updated = res.course;
      setCourses((prev) => prev.map((c) => (c.id === updated.id ? updated : c)));
      if (selectedCourse?.id === updated.id) {
        setSelectedCourse(updated);
      }
      setEditingCourse(null);
    } catch (err) {
      alert(err instanceof Error ? err.message : 'Error updating course');
    }
  };

  const filteredCourses = courses.filter((c) => {
    const matchesSearch =
      c.title.toLowerCase().includes(searchTerm.toLowerCase()) ||
      c.code.toLowerCase().includes(searchTerm.toLowerCase()) ||
      (c.department?.name && c.department.name.toLowerCase().includes(searchTerm.toLowerCase()));
    return matchesSearch;
  });

  return (
    <div className="courses-view">
      <div className="view-header">
        <div>
          <h2>Courses & Curricula</h2>
          <p>Explore college course catalogues, instructor assignments, and active student enrolments</p>
        </div>
        <div className="view-actions">
          <button className="btn btn-secondary" onClick={fetchCourses} title="Refresh catalog">
            <RefreshCw size={15} className={loading ? 'spin' : ''} />
            <span>Refresh</span>
          </button>
          {canCreateCourse && (
            <button className="btn btn-primary" onClick={() => setIsCreateOpen(true)}>
              <Plus size={16} />
              <span>Create Course</span>
            </button>
          )}
        </div>
      </div>

      {error && <div className="alert alert-error">{error}</div>}

      <div className="courses-toolbar">
        <div className="search-wrap">
          <Search size={16} className="search-icon" />
          <input
            type="text"
            placeholder="Search by course code, title, or keyword..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
          />
        </div>

        <div className="filter-group">
          <select value={deptFilter} onChange={(e) => setDeptFilter(e.target.value)}>
            <option value="">All Departments</option>
            {departments.map((d) => (
              <option key={d.id} value={d.id}>{d.name} ({d.code})</option>
            ))}
          </select>

          {user && (
            <div className="view-toggle">
              <button
                className={`toggle-btn ${viewFilter === 'all' ? 'active' : ''}`}
                onClick={() => setViewFilter('all')}
              >
                All Courses
              </button>
              <button
                className={`toggle-btn ${viewFilter === 'my' ? 'active' : ''}`}
                onClick={() => setViewFilter('my')}
              >
                My Enrolled / Taught
              </button>
            </div>
          )}
        </div>
      </div>

      {filteredCourses.length === 0 ? (
        <div className="empty-state">
          <BookOpen size={44} className="empty-state-icon" />
          <h3>No courses found</h3>
          <p>Try adjusting your search filters or create a new course using the action above.</p>
        </div>
      ) : (
        <div className="courses-grid">
          {filteredCourses.map((c) => (
            <article key={c.id} className="course-card">
              <div className="course-card-top">
                <div className="course-badges">
                  <span className="card-tag">{c.code}</span>
                  <span className="badge badge-credits">{c.credits} Credits</span>
                </div>
                <span className={`status ${c.status === 'published' ? 'ok' : 'pending'}`}>
                  {c.status}
                </span>
              </div>

              <h3>{c.title}</h3>
              <p className="course-dept">{c.department?.name ?? 'Department General'}</p>
              <p className="course-desc">{c.description || 'Comprehensive curriculum with practical labs.'}</p>

              <div className="course-meta-row">
                <span><GraduationCap size={14} /> Sem {c.semester_number ?? 1}</span>
                <span><Users size={14} /> {c.enrolments_count ?? 0} Enrolled</span>
              </div>

              <div className="course-card-footer">
                <button
                  type="button"
                  className="btn-link"
                  onClick={() => setSelectedCourse(c)}
                >
                  <FileText size={14} /> Syllabus & Details
                </button>

                {canCreateCourse && (
                  <button
                    type="button"
                    className="btn btn-secondary btn-sm"
                    title="Edit Course"
                    onClick={() => handleOpenEdit(c)}
                  >
                    <Edit2 size={13} /> Edit
                  </button>
                )}

                {c.is_enrolled || canCreateCourse ? (
                  <button
                    className="btn btn-secondary btn-sm"
                    onClick={() => onOpenLearning(c.id)}
                  >
                    <BookOpen size={13} /> Lessons Player
                  </button>
                ) : user ? (
                  <>
                    <button
                      className="btn btn-secondary btn-sm"
                      onClick={() => onOpenLearning(c.id)}
                    >
                      <BookOpen size={13} /> Preview Lessons
                    </button>
                    <button
                      className="btn btn-primary btn-sm"
                      onClick={() => handleEnroll(c.id)}
                    >
                      Enroll Now
                    </button>
                  </>
                ) : (
                  <button
                    className="btn btn-primary btn-sm"
                    onClick={() => handleEnroll(c.id)}
                  >
                    Enroll Now
                  </button>
                )}
              </div>
            </article>
          ))}
        </div>
      )}

      {/* Course Details Modal */}
      {selectedCourse && (
        <div className="modal-backdrop" onClick={() => setSelectedCourse(null)}>
          <div className="modal-dialog modal-wide course-details-dialog" onClick={(e) => e.stopPropagation()}>
            <div className="modal-header">
              <div>
                <span className="card-tag">{selectedCourse.code}</span>
                <h3>{selectedCourse.title}</h3>
                <small>{selectedCourse.department?.name} · {selectedCourse.credits} Credits · {selectedCourse.level}</small>
              </div>
              <button className="btn-close" onClick={() => setSelectedCourse(null)}><X size={18} /></button>
            </div>

            <div className="course-modal-body">
              <div className="modal-section">
                <h4>Description & Overview</h4>
                <p>{selectedCourse.description || 'No detailed description available.'}</p>
              </div>

              <div className="modal-section">
                <h4>Instructors & Faculty</h4>
                {selectedCourse.instructors && selectedCourse.instructors.length > 0 ? (
                  <div className="instructors-list">
                    {selectedCourse.instructors.map((inst) => {
                      const roleLabel = inst.role === 'admin'
                        ? 'Admin - HoD'
                        : inst.role === 'instructor'
                        ? 'Instructor - Asst. HoD'
                        : inst.role === 'lead'
                        ? 'Lead - Faculty'
                        : inst.role.toUpperCase();
                      return (
                        <div key={inst.id} className="instructor-badge">
                          <UserCheck size={15} />
                          <div>
                            <strong>{inst.user?.name ?? 'Faculty Member'}</strong>
                            <small>Role: {roleLabel}</small>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                ) : (
                  <p className="text-muted">No instructors assigned yet.</p>
                )}
              </div>

              <div className="modal-section">
                <h4>Curriculum & Syllabus</h4>
                <pre className="syllabus-box">{selectedCourse.syllabus || 'Syllabus topics to be uploaded by instructor.'}</pre>
              </div>

              {selectedCourse.video_url && (() => {
                const embed = getVideoEmbedInfo(selectedCourse.video_url);
                if (!embed) return null;
                return (
                  <div className="modal-section">
                    <h4>Course Video</h4>
                    {embed.kind === 'iframe' ? (
                      <div style={{ position: 'relative', paddingBottom: '56.25%', height: 0, overflow: 'hidden', borderRadius: '8px', background: '#0f172a' }}>
                        <iframe
                          src={embed.src}
                          title={selectedCourse.title}
                          allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                          allowFullScreen
                          style={{ position: 'absolute', top: 0, left: 0, width: '100%', height: '100%', border: 0 }}
                        />
                      </div>
                    ) : (
                      <video controls src={embed.src} style={{ width: '100%', maxHeight: '360px', borderRadius: '8px', background: '#0f172a' }} />
                    )}
                  </div>
                );
              })()}

              {selectedCourse.materials && selectedCourse.materials.length > 0 && (
                <div className="modal-section">
                  <h4>Course Materials &amp; Attachments ({selectedCourse.materials.length})</h4>
                  <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))', gap: '10px' }}>
                    {selectedCourse.materials.map((mat, idx) => {
                      const resolvedUrl = mat.url.startsWith('http') || mat.url.startsWith('/api/')
                        ? mat.url
                        : `/api/v1/courses/${selectedCourse.id}/attachment?path=${encodeURIComponent(mat.url)}`;
                      return (
                        <div key={idx} style={{ border: '1px solid #e2e8f0', borderRadius: '8px', padding: '10px', background: '#f8fafc' }}>
                          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '6px' }}>
                            <span className="badge badge-accent" style={{ fontSize: '10px', textTransform: 'uppercase' }}>{mat.type}</span>
                            <a href={resolvedUrl} target="_blank" rel="noreferrer" style={{ fontSize: '12px', fontWeight: 600 }}>Open / Download</a>
                          </div>
                          {mat.type === 'image' && (
                            <img src={resolvedUrl} alt={mat.title} style={{ width: '100%', height: '110px', objectFit: 'cover', borderRadius: '6px', marginBottom: '6px' }} />
                          )}
                          <div style={{ fontSize: '13px', fontWeight: 600, wordBreak: 'break-word' }}>{mat.title}</div>
                        </div>
                      );
                    })}
                  </div>
                </div>
              )}
            </div>

            <div className="modal-footer">
              <button className="btn btn-secondary" onClick={() => setSelectedCourse(null)}>Close</button>
              {canCreateCourse && (
                <button
                  className="btn btn-secondary"
                  onClick={() => {
                    handleOpenEdit(selectedCourse);
                    setSelectedCourse(null);
                  }}
                >
                  <Edit2 size={14} /> Edit Course
                </button>
              )}
              {!selectedCourse.is_enrolled && (
                <button
                  className="btn btn-primary"
                  onClick={() => {
                    handleEnroll(selectedCourse.id);
                    setSelectedCourse(null);
                  }}
                >
                  Enroll in this Course
                </button>
              )}
            </div>
          </div>
        </div>
      )}

      {/* Create Course Modal */}
      {isCreateOpen && (
        <div className="modal-backdrop" onClick={() => setIsCreateOpen(false)}>
          <div className="modal-dialog modal-wide course-editor-dialog" onClick={(e) => e.stopPropagation()}>
            <div className="modal-header">
              <div>
                <h3>Create New Course</h3>
                <p>Register a course under a department and specify credits</p>
              </div>
              <button className="btn-close" onClick={() => setIsCreateOpen(false)}><X size={18} /></button>
            </div>

            <form onSubmit={handleCreateCourse} className="modal-form">
              <div className="course-form-grid course-form-grid-two">
                <div className="form-group">
                  <label>Programme</label>
                  <select
                    value={newProgId}
                    disabled={!isInstitutionAdmin}
                    onChange={(e) => {
                      const pId = e.target.value;
                      setNewProgId(pId);
                      const matching = getDepartmentsForProgramme(pId);
                      setNewDeptId(matching.length > 0 ? matching[0].id : '');
                    }}
                  >
                    <option value="">General / All Programmes</option>
                    {programmes.map((p) => (
                      <option key={p.id} value={p.id}>{p.name} ({p.code})</option>
                    ))}
                  </select>
                </div>
                <div className="form-group">
                  <label>Department</label>
                  <select
                    value={newDeptId}
                    disabled={!isInstitutionAdmin}
                    onChange={(e) => setNewDeptId(e.target.value)}
                    required
                  >
                    <option value="">
                      {newProgId && getDepartmentsForProgramme(newProgId).length === 0
                        ? 'No departments under selected programme'
                        : 'Select Department...'}
                    </option>
                    {getDepartmentsForProgramme(newProgId).map((d) => (
                      <option key={d.id} value={d.id}>{d.name} ({d.code})</option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="course-form-grid course-form-grid-code">
                <div className="form-group">
                  <label>Course Code</label>
                  <input
                    required
                    placeholder="e.g. CS101, MATH201"
                    value={newCode}
                    onChange={(e) => setNewCode(e.target.value.toUpperCase())}
                  />
                </div>
                <div className="form-group">
                  <label>Course Title</label>
                  <input
                    required
                    placeholder="e.g. Data Structures and Algorithms"
                    value={newTitle}
                    onChange={(e) => setNewTitle(e.target.value)}
                  />
                </div>
              </div>

              <div className="course-form-grid course-form-grid-four">
                <div className="form-group">
                  <label>Credits</label>
                  <input
                    type="number"
                    min={1}
                    max={10}
                    value={newCredits}
                    onChange={(e) => setNewCredits(parseInt(e.target.value))}
                  />
                </div>
                <div className="form-group">
                  <label>Level</label>
                  <select value={newLevel} onChange={(e) => setNewLevel(e.target.value)}>
                    <option value="Undergraduate">Undergraduate</option>
                    <option value="Postgraduate">Postgraduate</option>
                    <option value="Diploma">Diploma</option>
                    <option value="Certificate">Certificate</option>
                  </select>
                </div>
                <div className="form-group">
                  <label>Semester</label>
                  <input
                    type="number"
                    min={1}
                    max={12}
                    value={newSemester}
                    onChange={(e) => setNewSemester(parseInt(e.target.value))}
                  />
                </div>
                <div className="form-group">
                  <label>Status</label>
                  <select value={newStatus} onChange={(e) => setNewStatus(e.target.value as 'draft' | 'published')}>
                    <option value="published">Published</option>
                    <option value="draft">Draft</option>
                  </select>
                </div>
              </div>

              <div className="form-group">
                <label>Description</label>
                <textarea
                  rows={2}
                  placeholder="Summary of course topics and prerequisites..."
                  value={newDesc}
                  onChange={(e) => setNewDesc(e.target.value)}
                />
              </div>

              <div className="form-group">
                <label>Syllabus Units & Structure</label>
                <textarea
                  rows={4}
                  placeholder="Unit 1: Fundamentals...&#10;Unit 2: Core Concepts...&#10;Unit 3: Applications..."
                  value={newSyllabus}
                  onChange={(e) => setNewSyllabus(e.target.value)}
                />
              </div>

              <div style={{ borderTop: '1px solid #e2e8f0', paddingTop: '12px', marginTop: '6px' }}>
                <h4 style={{ fontSize: '14px', marginBottom: '10px', display: 'flex', alignItems: 'center', gap: '6px' }}>
                  <Video size={15} /> Course Media, Documents &amp; Video Link Embedder
                </h4>
                <div className="form-group">
                  <label>Video Link Embedder (YouTube, Vimeo, Loom, or direct MP4 URL)</label>
                  <input
                    type="url"
                    placeholder="https://www.youtube.com/watch?v=... or https://vimeo.com/..."
                    value={newVideoUrl}
                    onChange={(e) => setNewVideoUrl(e.target.value)}
                  />
                  {newVideoUrl && (() => {
                    const embed = getVideoEmbedInfo(newVideoUrl);
                    if (!embed) return null;
                    return (
                      <div style={{ marginTop: '8px', borderRadius: '8px', overflow: 'hidden', border: '1px solid #cbd5e1' }}>
                        {embed.kind === 'iframe' ? (
                          <iframe
                            src={embed.src}
                            title="Video preview"
                            style={{ width: '100%', height: '200px', border: 0 }}
                            allowFullScreen
                          />
                        ) : (
                          <video controls src={embed.src} style={{ width: '100%', maxHeight: '200px', background: '#000' }} />
                        )}
                      </div>
                    );
                  })()}
                </div>

                <div className="form-group">
                  <label style={{ display: 'flex', alignItems: 'center', gap: '6px' }}>
                    <Upload size={14} /> Upload PDF, DOCX, Excel, Images, or Video Files
                  </label>
                  <input
                    type="file"
                    multiple
                    accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.png,.jpg,.jpeg,.gif,.webp,.mp4,.webm,.mov"
                    disabled={uploadingMedia}
                    onChange={(e) => handleUploadCourseFiles(e.target.files, 'create')}
                  />
                  {uploadingMedia && <small style={{ color: '#0284c7' }}>Uploading file(s)...</small>}
                  {newMaterials.length > 0 && (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: '6px', marginTop: '8px' }}>
                      {newMaterials.map((mat, idx) => (
                        <div key={idx} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', background: '#f8fafc', border: '1px solid #e2e8f0', borderRadius: '6px', padding: '6px 10px' }}>
                          <span style={{ fontSize: '13px' }}>
                            <strong style={{ textTransform: 'uppercase', marginRight: '8px', color: '#0f766e' }}>[{mat.type}]</strong>
                            {mat.title}
                          </span>
                          <button
                            type="button"
                            className="btn btn-link btn-sm"
                            style={{ color: '#ef4444' }}
                            onClick={() => setNewMaterials((prev) => prev.filter((_, i) => i !== idx))}
                          >
                            <Trash2 size={13} />
                          </button>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              </div>

              <button type="submit" className="btn btn-primary btn-block" disabled={uploadingMedia}>
                Save & Publish Course
              </button>
            </form>
          </div>
        </div>
      )}

      {/* Edit Course Modal */}
      {editingCourse && (
        <div className="modal-backdrop" onClick={() => setEditingCourse(null)}>
          <div className="modal-dialog modal-wide course-editor-dialog" onClick={(e) => e.stopPropagation()}>
            <div className="modal-header">
              <div>
                <h3>Edit Course: {editingCourse.code}</h3>
                <p>Modify course information, credits, syllabus, and publication status</p>
              </div>
              <button className="btn-close" onClick={() => setEditingCourse(null)}><X size={18} /></button>
            </div>

            <form onSubmit={handleUpdateCourse} className="modal-form">
              <div className="course-form-grid course-form-grid-two">
                <div className="form-group">
                  <label>Programme</label>
                  <select
                    value={editProgId}
                    disabled={!isInstitutionAdmin}
                    onChange={(e) => {
                      const pId = e.target.value;
                      setEditProgId(pId);
                      const matching = getDepartmentsForProgramme(pId);
                      setEditDeptId(matching.length > 0 ? matching[0].id : '');
                    }}
                  >
                    <option value="">General / All Programmes</option>
                    {programmes.map((p) => (
                      <option key={p.id} value={p.id}>{p.name} ({p.code})</option>
                    ))}
                  </select>
                </div>
                <div className="form-group">
                  <label>Department</label>
                  <select
                    value={editDeptId}
                    disabled={!isInstitutionAdmin}
                    onChange={(e) => setEditDeptId(e.target.value)}
                    required
                  >
                    <option value="">
                      {editProgId && getDepartmentsForProgramme(editProgId).length === 0
                        ? 'No departments under selected programme'
                        : 'Select Department...'}
                    </option>
                    {getDepartmentsForProgramme(editProgId).map((d) => (
                      <option key={d.id} value={d.id}>{d.name} ({d.code})</option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="course-form-grid course-form-grid-code">
                <div className="form-group">
                  <label>Course Code</label>
                  <input
                    required
                    placeholder="e.g. CS101, MATH201"
                    value={editCode}
                    onChange={(e) => setEditCode(e.target.value.toUpperCase())}
                  />
                </div>
                <div className="form-group">
                  <label>Course Title</label>
                  <input
                    required
                    placeholder="e.g. Data Structures and Algorithms"
                    value={editTitle}
                    onChange={(e) => setEditTitle(e.target.value)}
                  />
                </div>
              </div>

              <div className="course-form-grid course-form-grid-four">
                <div className="form-group">
                  <label>Credits</label>
                  <input
                    type="number"
                    min={1}
                    max={12}
                    value={editCredits}
                    onChange={(e) => setEditCredits(parseInt(e.target.value) || 1)}
                  />
                </div>
                <div className="form-group">
                  <label>Level</label>
                  <select value={editLevel} onChange={(e) => setEditLevel(e.target.value)}>
                    <option value="Undergraduate">Undergraduate</option>
                    <option value="Postgraduate">Postgraduate</option>
                    <option value="Diploma">Diploma</option>
                    <option value="Certificate">Certificate</option>
                  </select>
                </div>
                <div className="form-group">
                  <label>Semester</label>
                  <input
                    type="number"
                    min={1}
                    max={16}
                    value={editSemester}
                    onChange={(e) => setEditSemester(parseInt(e.target.value) || 1)}
                  />
                </div>
                <div className="form-group">
                  <label>Status</label>
                  <select value={editStatus} onChange={(e) => setEditStatus(e.target.value as 'draft' | 'published' | 'archived')}>
                    <option value="published">Published</option>
                    <option value="draft">Draft</option>
                    <option value="archived">Archived</option>
                  </select>
                </div>
              </div>

              <div className="form-group">
                <label>Description</label>
                <textarea
                  rows={2}
                  placeholder="Summary of course topics and prerequisites..."
                  value={editDesc}
                  onChange={(e) => setEditDesc(e.target.value)}
                />
              </div>

              <div className="form-group">
                <label>Syllabus Units & Structure</label>
                <textarea
                  rows={4}
                  placeholder="Unit 1: Fundamentals...&#10;Unit 2: Core Concepts...&#10;Unit 3: Applications..."
                  value={editSyllabus}
                  onChange={(e) => setEditSyllabus(e.target.value)}
                />
              </div>

              <div style={{ borderTop: '1px solid #e2e8f0', paddingTop: '12px', marginTop: '6px' }}>
                <h4 style={{ fontSize: '14px', marginBottom: '10px', display: 'flex', alignItems: 'center', gap: '6px' }}>
                  <Video size={15} /> Course Media, Documents &amp; Video Link Embedder
                </h4>
                <div className="form-group">
                  <label>Video Link Embedder (YouTube, Vimeo, Loom, or direct MP4 URL)</label>
                  <input
                    type="url"
                    placeholder="https://www.youtube.com/watch?v=... or https://vimeo.com/..."
                    value={editVideoUrl}
                    onChange={(e) => setEditVideoUrl(e.target.value)}
                  />
                </div>
                <div className="form-group">
                  <label style={{ display: 'flex', alignItems: 'center', gap: '6px' }}>
                    <Upload size={14} /> Upload PDF, DOCX, Excel, Images, or Video Files
                  </label>
                  <input
                    type="file"
                    multiple
                    accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.png,.jpg,.jpeg,.gif,.webp,.mp4,.webm,.mov"
                    disabled={uploadingMedia}
                    onChange={(e) => handleUploadCourseFiles(e.target.files, 'edit')}
                  />
                  {editMaterials.length > 0 && (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: '6px', marginTop: '8px' }}>
                      {editMaterials.map((mat, idx) => (
                        <div key={idx} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', background: '#f8fafc', border: '1px solid #e2e8f0', borderRadius: '6px', padding: '6px 10px' }}>
                          <span style={{ fontSize: '13px' }}>
                            <strong style={{ textTransform: 'uppercase', marginRight: '8px', color: '#0f766e' }}>[{mat.type}]</strong>
                            {mat.title}
                          </span>
                          <button
                            type="button"
                            className="btn btn-link btn-sm"
                            style={{ color: '#ef4444' }}
                            onClick={() => setEditMaterials((prev) => prev.filter((_, i) => i !== idx))}
                          >
                            <Trash2 size={13} />
                          </button>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              </div>

              <button type="submit" className="btn btn-primary btn-block" disabled={uploadingMedia}>
                Save Changes
              </button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
