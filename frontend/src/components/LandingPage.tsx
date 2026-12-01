import React, { useEffect, useRef, useState } from 'react';
import {
  Award,
  BookOpen,
  Clock,
  GraduationCap,
  Layers,
  Menu,
  Radio,
  Search,
  ShieldCheck,
  Sparkles,
  Users,
  X,
} from 'lucide-react';
import { apiRequest } from '../api/client';

interface PublicCourse {
  id: string;
  code: string;
  title: string;
  department: string;
  programme: string;
}

interface LandingPageProps {
  onSignIn: () => void;
  version: string;
}

export const LandingPage: React.FC<LandingPageProps> = ({ onSignIn, version }) => {
  const [mobileNavOpen, setMobileNavOpen] = useState(false);
  const [showAboutModal, setShowAboutModal] = useState(false);
  const aboutTriggerRef = useRef<HTMLButtonElement | null>(null);
  const aboutDialogRef = useRef<HTMLDivElement | null>(null);
  const [showCatalogue, setShowCatalogue] = useState(false);
  const [courses, setCourses] = useState<PublicCourse[]>([]);
  const [loadingCourses, setLoadingCourses] = useState(false);
  const [coursesError, setCoursesError] = useState<string | null>(null);
  const [courseSearch, setCourseSearch] = useState('');

  useEffect(() => {
    if (!showAboutModal) return;

    const dialog = aboutDialogRef.current;
    if (!dialog) return;

    const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    const getFocusable = () => Array.from(dialog.querySelectorAll<HTMLElement>(focusableSelector));
    const focusable = getFocusable();
    (focusable[0] ?? dialog).focus();

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        setShowAboutModal(false);
        return;
      }

      if (event.key !== 'Tab') return;

      const currentFocusable = getFocusable();
      if (currentFocusable.length === 0) {
        event.preventDefault();
        dialog.focus();
        return;
      }

      const first = currentFocusable[0];
      const last = currentFocusable[currentFocusable.length - 1];
      const activeElement = document.activeElement;

      if (event.shiftKey && (activeElement === first || !dialog.contains(activeElement))) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (activeElement === last || !dialog.contains(activeElement))) {
        event.preventDefault();
        first.focus();
      }
    };

    document.addEventListener('keydown', handleKeyDown);
    return () => {
      document.removeEventListener('keydown', handleKeyDown);
      if (aboutTriggerRef.current?.isConnected) {
        aboutTriggerRef.current.focus();
      }
    };
  }, [showAboutModal]);

  const handleNavClick = (id: string) => {
    setMobileNavOpen(false);
    const el = document.getElementById(id);
    if (el) {
      el.scrollIntoView({ behavior: 'smooth' });
    }
  };

  const handleCoursesClick = async () => {
    setMobileNavOpen(false);
    setShowCatalogue(true);
    setTimeout(() => {
      document.getElementById('public-catalogue')?.scrollIntoView({ behavior: 'smooth' });
    }, 50);

    if (courses.length > 0 || loadingCourses) return;

    setLoadingCourses(true);
    setCoursesError(null);
    try {
      const res = await apiRequest<{ data: PublicCourse[] }>('/integrations/wordpress/catalogue');
      setCourses(res.data || []);
    } catch (err: any) {
      setCoursesError(err?.message || 'Unable to load public course catalogue.');
    } finally {
      setLoadingCourses(false);
    }
  };

  const filteredCourses = courses.filter((c) => {
    const q = courseSearch.trim().toLowerCase();
    if (!q) return true;
    return (
      c.title.toLowerCase().includes(q) ||
      c.code.toLowerCase().includes(q) ||
      (c.department || '').toLowerCase().includes(q) ||
      (c.programme || '').toLowerCase().includes(q)
    );
  });

  return (
    <div className="landing-page">
      <div className="landing-blob landing-blob-top" aria-hidden="true" />
      <div className="landing-blob landing-blob-bottom" aria-hidden="true" />

      <header className="landing-nav">
        <div className="landing-nav-inner">
          <a href="#top" className="landing-logo-link" onClick={(e) => { e.preventDefault(); window.scrollTo({ top: 0, behavior: 'smooth' }); }}>
            <img src="/logo.png" alt="EduCare Learning Management System" className="landing-logo-img" />
          </a>

          <nav className={`landing-links ${mobileNavOpen ? 'open' : ''}`} aria-label="Primary navigation">
            <button type="button" className="landing-link-btn" onClick={() => handleNavClick('features')}>Features</button>
            <button type="button" className="landing-link-btn" onClick={handleCoursesClick}>Courses</button>
            <button
              type="button"
              className="landing-link-btn"
              onClick={(event) => {
                aboutTriggerRef.current = event.currentTarget;
                setShowAboutModal(true);
              }}
            >
              About Us
            </button>
            <button type="button" className="landing-link-btn" onClick={() => handleNavClick('resources')}>Resources</button>
            <div className="landing-mobile-actions">
              <button type="button" className="landing-btn-outline" onClick={() => { setMobileNavOpen(false); onSignIn(); }}>
                Sign In
              </button>
              <button type="button" className="landing-btn-primary" onClick={() => { setMobileNavOpen(false); onSignIn(); }}>
                Get Started
              </button>
            </div>
          </nav>

          <div className="landing-actions">
            <button type="button" className="landing-btn-outline" onClick={onSignIn}>
              Sign In
            </button>
            <button type="button" className="landing-btn-primary" onClick={onSignIn}>
              Get Started
            </button>
          </div>

          <button
            type="button"
            className="landing-hamburger"
            onClick={() => setMobileNavOpen((prev) => !prev)}
            aria-label={mobileNavOpen ? 'Close navigation menu' : 'Open navigation menu'}
            aria-expanded={mobileNavOpen}
          >
            {mobileNavOpen ? <X size={22} /> : <Menu size={22} />}
          </button>
        </div>
      </header>

      <main className="landing-main" id="top">
        <section className="landing-hero">
          <div className="landing-hero-copy">
            <h1>Empower Your Learning &amp; Growth</h1>
            <p className="landing-subtitle">
              Welcome to EduCare — A comprehensive Learning Management System designed to inspire,
              collaborate, and succeed.
            </p>

            <div className="landing-hero-cta">
              <button type="button" className="landing-btn-primary landing-btn-lg" onClick={onSignIn}>
                Get Started
              </button>
              <button type="button" className="landing-btn-outline landing-btn-lg" onClick={onSignIn}>
                Sign In
              </button>
            </div>

            <div className="landing-hero-highlights">
              <div className="landing-highlight-item">
                <span className="landing-highlight-icon"><BookOpen size={20} /></span>
                <span>Interactive<br />Courses</span>
              </div>
              <div className="landing-highlight-item">
                <span className="landing-highlight-icon"><Clock size={20} /></span>
                <span>Real-time<br />Tracking</span>
              </div>
              <div className="landing-highlight-item">
                <span className="landing-highlight-icon"><Users size={20} /></span>
                <span>Collaborative<br />Tools</span>
              </div>
            </div>
          </div>

          <div className="landing-hero-visual" aria-hidden="true">
            <div className="landing-visual-glow" />

            {/* Floating Donut Card */}
            <div className="landing-float-card landing-float-progress">
              <div className="landing-float-title">Student Progress</div>
              <div className="landing-donut-wrap">
                <div className="landing-donut-ring">
                  <span>68%</span>
                </div>
              </div>
              <div className="landing-donut-legend">
                <span><i className="dot-blue" /> Modules</span>
                <span><i className="dot-teal" /> Exams</span>
              </div>
            </div>

            {/* Laptop Mockup */}
            <div className="landing-laptop">
              <div className="landing-laptop-screen">
                <div className="mock-sidebar">
                  <div className="mock-brand">
                    <img src="/logo-icon.png" alt="" />
                    <span>EduCare</span>
                  </div>
                  <div className="mock-nav-item active" />
                  <div className="mock-nav-item" />
                  <div className="mock-nav-item" />
                  <div className="mock-nav-item" />
                </div>
                <div className="mock-content">
                  <div className="mock-topbar">
                    <strong>Student Dashboard</strong>
                    <div className="mock-avatar" />
                  </div>
                  <div className="mock-grid">
                    <div className="mock-chart-card">
                      <div className="mock-card-label">Student Progress</div>
                      <div className="mock-bars">
                        <span style={{ height: '38%' }} />
                        <span style={{ height: '55%' }} />
                        <span style={{ height: '48%' }} />
                        <span style={{ height: '72%' }} />
                        <span style={{ height: '86%' }} />
                        <span style={{ height: '65%' }} />
                        <span style={{ height: '78%' }} />
                        <span style={{ height: '92%' }} />
                      </div>
                    </div>
                    <div className="mock-banner-card">
                      <img src="/logo-icon.png" alt="" />
                    </div>
                  </div>
                  <div className="mock-courses-row">
                    <div className="mock-course-tile tile-blue">
                      <BookOpen size={14} />
                      <span>Interactive Courses</span>
                    </div>
                    <div className="mock-course-tile tile-teal">
                      <Radio size={14} />
                      <span>Live Classroom</span>
                    </div>
                    <div className="mock-course-tile tile-indigo">
                      <Sparkles size={14} />
                      <span>AI Study Tutor</span>
                    </div>
                  </div>
                </div>
              </div>
              <div className="landing-laptop-base" />
            </div>

            {/* Floating Brand Emblem Badge */}
            <div className="landing-float-badge">
              <img src="/logo-icon.png" alt="" />
            </div>
          </div>
        </section>

        {showCatalogue && (
          <section className="landing-section landing-catalogue-section" id="public-catalogue">
            <div className="landing-catalogue-head">
              <div>
                <span className="landing-pill-tag">PUBLIC COURSE CATALOGUE</span>
                <h2>Explore Published Courses</h2>
              </div>
              <div className="landing-catalogue-controls">
                <div className="landing-search-box">
                  <Search size={16} />
                  <input
                    type="text"
                    value={courseSearch}
                    onChange={(e) => setCourseSearch(e.target.value)}
                    placeholder="Search by course, programme, or department..."
                  />
                </div>
                <button
                  type="button"
                  className="landing-btn-outline"
                  onClick={() => setShowCatalogue(false)}
                >
                  Close
                </button>
              </div>
            </div>

            {loadingCourses ? (
              <div className="landing-catalogue-state">Loading published courses...</div>
            ) : coursesError ? (
              <div className="landing-catalogue-state error">{coursesError}</div>
            ) : filteredCourses.length === 0 ? (
              <div className="landing-catalogue-state">
                {courses.length === 0
                  ? 'No published courses are available in the catalogue yet.'
                  : 'No courses match your search.'}
              </div>
            ) : (
              <div className="landing-catalogue-grid">
                {filteredCourses.map((course) => (
                  <article className="landing-course-card" key={course.id}>
                    <div className="landing-course-meta">
                      <span className="landing-course-code">{course.code}</span>
                      <span className="landing-course-dept">{course.department}</span>
                    </div>
                    <h3>{course.title}</h3>
                    <div className="landing-course-details">
                      <span><GraduationCap size={14} /> Programme: {course.programme || 'General'}</span>
                    </div>
                    <button type="button" className="landing-btn-primary landing-course-cta" onClick={onSignIn}>
                      Sign in to access course
                    </button>
                  </article>
                ))}
              </div>
            )}
          </section>
        )}

        <section className="landing-section" id="features">
          <div className="landing-section-head">
            <span className="landing-pill-tag">PLATFORM CAPABILITIES</span>
            <h2>Everything your institution needs in one place</h2>
          </div>
          <div className="landing-feature-grid">
            <article className="landing-feature-card">
              <div className="landing-feature-icon"><BookOpen size={22} /></div>
              <h3>Interactive Courses</h3>
              <p>Structured curricula with video lessons, downloadable study materials, and self-paced progress tracking.</p>
            </article>
            <article className="landing-feature-card" id="courses">
              <div className="landing-feature-icon"><Clock size={22} /></div>
              <h3>Real-time Assessments</h3>
              <p>Timed online examinations, coursework submissions, automated grading, and instant academic feedback.</p>
            </article>
            <article className="landing-feature-card" id="about">
              <div className="landing-feature-icon"><Radio size={22} /></div>
              <h3>Live Classroom &amp; Collaboration</h3>
              <p>Integrated live sessions, attendance logs, announcements, and course-grounded AI study assistance.</p>
            </article>
            <article className="landing-feature-card" id="resources">
              <div className="landing-feature-icon"><Award size={22} /></div>
              <h3>Verified Certificates</h3>
              <p>Tamper-evident digital certificates with instant public verification codes upon course completion.</p>
            </article>
          </div>
        </section>
      </main>

      <footer className="landing-footer">
        <p className="footnote">Educare LMS v{version}</p>
      </footer>

      {showAboutModal && (
        <div
          className="modal-backdrop"
          onClick={() => setShowAboutModal(false)}
          role="dialog"
          aria-modal="true"
          aria-labelledby="about-educare-title"
        >
          <div
            ref={aboutDialogRef}
            className="modal-dialog landing-about-modal"
            onClick={(e) => e.stopPropagation()}
            tabIndex={-1}
          >
            <div className="modal-header">
              <div className="login-modal-brand">
                <img src="/logo.png" alt="EduCare Learning Management System" className="login-logo-img" />
                <div>
                  <h3 id="about-educare-title">About EduCare LMS</h3>
                  <p>Comprehensive College Learning Management System &middot; v{version}</p>
                </div>
              </div>
              <button
                type="button"
                className="btn-close"
                onClick={() => setShowAboutModal(false)}
                aria-label="Close About Us dialog"
              >
                <X size={18} />
              </button>
            </div>

            <div className="landing-about-body">
              <p className="landing-about-lead">
                <strong>EduCare</strong> is a full-featured, role-based Learning Management System built for
                higher-education institutions, bringing academic administration, teaching, assessments, and
                student engagement into one unified portal.
              </p>

              <div className="landing-about-grid">
                <div className="landing-about-item">
                  <Layers size={18} />
                  <div>
                    <strong>Academic &amp; Role Management</strong>
                    <span>Organizes departments, programmes, sessions, semesters, and batches with dedicated portals for Admins, HODs, Teachers, and Students.</span>
                  </div>
                </div>
                <div className="landing-about-item">
                  <BookOpen size={18} />
                  <div>
                    <strong>Courses, Lessons &amp; Assignments</strong>
                    <span>Structured curricula with video/document lessons, progress tracking, coursework submissions, and instructor grading.</span>
                  </div>
                </div>
                <div className="landing-about-item">
                  <Clock size={18} />
                  <div>
                    <strong>Exams, Question Banks &amp; Attendance</strong>
                    <span>Server-timed online exams, reusable question banks, automated evaluation, and session-wise attendance logs.</span>
                  </div>
                </div>
                <div className="landing-about-item">
                  <Sparkles size={18} />
                  <div>
                    <strong>Live Classroom &amp; AI Study Tutor</strong>
                    <span>Integrated live video sessions (Jitsi, Google Meet, Zoom), campus announcements, and a course-grounded AI Learning Assistant.</span>
                  </div>
                </div>
                <div className="landing-about-item">
                  <Award size={18} />
                  <div>
                    <strong>Analytics &amp; Verified Certificates</strong>
                    <span>Real-time institutional, faculty, and student analytics with CSV exports and verifiable completion certificates.</span>
                  </div>
                </div>
                <div className="landing-about-item">
                  <ShieldCheck size={18} />
                  <div>
                    <strong>Security, Audit Logs &amp; Backups</strong>
                    <span>Policy-enforced access control, institutional audit trails, and encrypted database backup &amp; recovery.</span>
                  </div>
                </div>
              </div>

              <div className="landing-about-footer">
                <button
                  type="button"
                  className="landing-btn-outline"
                  onClick={() => setShowAboutModal(false)}
                >
                  Close
                </button>
                <button
                  type="button"
                  className="landing-btn-primary"
                  onClick={() => {
                    setShowAboutModal(false);
                    onSignIn();
                  }}
                >
                  Sign In to Portal
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
