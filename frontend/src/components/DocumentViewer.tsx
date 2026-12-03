import React, { useEffect, useState } from 'react';
import * as XLSX from 'xlsx';
import mammoth from 'mammoth';
import DOMPurify from 'dompurify';
import {
  AlertCircle,
  Download,
  ExternalLink,
  Eye,
  FileSpreadsheet,
  FileText,
  Maximize2,
  Minimize2,
  PlayCircle,
  RefreshCw,
  Search,
  Table
} from 'lucide-react';

const SPREADSHEET_PAGE_SIZE = 100;

const APPROVED_EMBED_HOSTS = new Set([
  'youtube.com',
  'www.youtube.com',
  'youtube-nocookie.com',
  'www.youtube-nocookie.com',
  'player.vimeo.com',
  'vimeo.com',
  'docs.google.com',
  'drive.google.com',
  'loom.com',
  'www.loom.com',
  'teams.microsoft.com',
  'zoom.us',
]);

function extractRawSrc(input: string): string {
  const trimmed = input.trim();
  if (!/^<iframe(?:\s|>)/i.test(trimmed)) {
    return trimmed;
  }

  const parsedDocument = new DOMParser().parseFromString(trimmed, 'text/html');
  return parsedDocument.querySelector('iframe')?.getAttribute('src')?.trim() || '';
}

function resolveHttpUrl(candidate: string): URL | null {
  if (candidate.startsWith('//') || candidate.startsWith('\\\\') || candidate.startsWith('/\\')) {
    return null;
  }

  try {
    const parsed = new URL(candidate, window.location.href);
    return parsed.protocol === 'https:' || parsed.protocol === 'http:' ? parsed : null;
  } catch {
    return null;
  }
}

function isLocalPath(candidate: string, parsed: URL): boolean {
  return candidate.startsWith('/')
    && !candidate.startsWith('//')
    && !candidate.startsWith('/\\')
    && parsed.origin === window.location.origin;
}

function isSafeHttpUrl(rawUrl: string): string | null {
  const candidate = extractRawSrc(rawUrl);
  const parsed = resolveHttpUrl(candidate);
  if (!parsed) {
    return null;
  }
  if (isLocalPath(candidate, parsed)) {
    return candidate;
  }
  return parsed.toString();
}

function extractApprovedEmbedUrl(input: string): string | null {
  const candidate = extractRawSrc(input);
  const parsed = resolveHttpUrl(candidate);
  if (!parsed) {
    return null;
  }
  if (isLocalPath(candidate, parsed)) {
    return candidate;
  }
  if (parsed.protocol !== 'https:') {
    return null;
  }

  const host = parsed.hostname.toLowerCase();
  if (host === window.location.hostname.toLowerCase() || APPROVED_EMBED_HOSTS.has(host)) {
    return parsed.toString();
  }

  return null;
}

function sanitizeDocxHtml(html: string): string {
  const parsedDocument = new DOMParser().parseFromString(html, 'text/html');
  const scopedIds = new Map<string, string>();

  parsedDocument.body.querySelectorAll('[id]').forEach((element) => {
    const id = element.getAttribute('id') || '';
    if (!/^[A-Za-z0-9_][A-Za-z0-9_.:-]{0,127}$/.test(id)) {
      element.removeAttribute('id');
      return;
    }

    const scopedId = `docx-${id}`;
    scopedIds.set(id, scopedId);
    element.setAttribute('id', scopedId);
  });

  parsedDocument.body.querySelectorAll('a[href^="#"]').forEach((anchor) => {
    const href = anchor.getAttribute('href') || '';
    let targetId = href.slice(1);
    try {
      targetId = decodeURIComponent(targetId);
    } catch {
      anchor.removeAttribute('href');
      return;
    }

    const scopedId = scopedIds.get(targetId);
    if (scopedId) {
      anchor.setAttribute('href', `#${encodeURIComponent(scopedId)}`);
    } else {
      anchor.removeAttribute('href');
    }
  });

  return DOMPurify.sanitize(parsedDocument.body.innerHTML, {
    ALLOWED_TAGS: [
      'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
      'p', 'br', 'hr', 'blockquote', 'pre', 'code',
      'ul', 'ol', 'li',
      'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'span',
      'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
      'a', 'img',
    ],
    ALLOWED_ATTR: ['href', 'src', 'alt', 'title', 'colspan', 'rowspan', 'class', 'id'],
    ALLOW_DATA_ATTR: false,
    FORBID_TAGS: ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'form'],
    FORBID_ATTR: ['srcdoc', 'onerror', 'onload', 'onclick', 'onmouseover'],
  });
}

interface DocumentViewerProps {
  type: 'video' | 'pdf' | 'doc' | 'word' | 'excel' | 'spreadsheet' | 'link' | 'embed' | 'text';
  url?: string | null;
  title?: string;
  fileName?: string | null;
  content?: string | null;
}

export const DocumentViewer: React.FC<DocumentViewerProps> = ({
  type,
  url,
  title = 'Course Material',
  fileName,
  content,
}) => {
  const [fullscreen, setFullscreen] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Word Document State
  const [docHtml, setDocHtml] = useState<string | null>(null);

  // Excel Spreadsheet State
  const [sheetNames, setSheetNames] = useState<string[]>([]);
  const [activeSheet, setActiveSheet] = useState<string>('');
  const [sheetData, setSheetData] = useState<any[][]>([]);
  const [workbookRef, setWorkbookRef] = useState<XLSX.WorkBook | null>(null);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);

  // Fallback iframe for Word / Office documents
  const [useIframeFallback, setUseIframeFallback] = useState(false);

  // Determine effective file extension or format
  const effectiveUrl = url || '';
  const detectedExt = (fileName || effectiveUrl).split('?')[0].split('.').pop()?.toLowerCase() || '';

  const isExcel = type === 'excel' || type === 'spreadsheet' || ['xlsx', 'xls', 'csv'].includes(detectedExt);
  const isWord = type === 'doc' || type === 'word' || ['docx', 'doc'].includes(detectedExt);
  const isPdf = type === 'pdf' || detectedExt === 'pdf';
  const isVideo = type === 'video' || ['mp4', 'webm', 'ogg', 'mov'].includes(detectedExt);
  const isLinkOrEmbed = type === 'link' || type === 'embed';

  // Load and parse Word docx
  useEffect(() => {
    if (!isWord || !effectiveUrl) {
      setDocHtml(null);
      return;
    }

    let isSubscribed = true;
    setLoading(true);
    setError(null);
    setUseIframeFallback(false);

    // If it's docx, try parsing with mammoth
    if (detectedExt === 'docx' || effectiveUrl.endsWith('.docx')) {
      fetch(effectiveUrl)
        .then((res) => {
          if (!res.ok) throw new Error(`HTTP error ${res.status}`);
          return res.arrayBuffer();
        })
        .then((buffer) => mammoth.convertToHtml({ arrayBuffer: buffer }))
        .then((result) => {
          if (isSubscribed) {
            setDocHtml(sanitizeDocxHtml(result.value));
            setLoading(false);
          }
        })
        .catch((err) => {
          if (isSubscribed) {
            console.warn('Direct docx render failed, falling back to viewer iframe', err);
            setUseIframeFallback(true);
            setLoading(false);
          }
        });
    } else {
      // For legacy .doc or web office link, fallback to Office/Google online viewer
      setUseIframeFallback(true);
      setLoading(false);
    }

    return () => {
      isSubscribed = false;
    };
  }, [isWord, effectiveUrl, detectedExt]);

  // Load and parse Excel spreadsheet
  useEffect(() => {
    setCurrentPage(1);
    if (!isExcel || !effectiveUrl) {
      setSheetNames([]);
      setSheetData([]);
      setWorkbookRef(null);
      return;
    }

    let isSubscribed = true;
    setLoading(true);
    setError(null);

    fetch(effectiveUrl)
      .then((res) => {
        if (!res.ok) throw new Error(`HTTP error ${res.status}`);
        return res.arrayBuffer();
      })
      .then((buffer) => {
        if (!isSubscribed) return;
        const wb = XLSX.read(buffer, { type: 'array' });
        setWorkbookRef(wb);
        setSheetNames(wb.SheetNames);
        if (wb.SheetNames.length > 0) {
          const firstSheet = wb.SheetNames[0];
          setActiveSheet(firstSheet);
          const data: any[][] = XLSX.utils.sheet_to_json(wb.Sheets[firstSheet], { header: 1 });
          setCurrentPage(1);
          setSheetData(data);
        }
        setLoading(false);
      })
      .catch((err) => {
        if (isSubscribed) {
          console.warn('Excel parse error', err);
          setError('Could not load spreadsheet data directly in browser.');
          setUseIframeFallback(true);
          setLoading(false);
        }
      });

    return () => {
      isSubscribed = false;
    };
  }, [isExcel, effectiveUrl]);

  // Change active sheet tab
  const handleSelectSheet = (name: string) => {
    if (!workbookRef) return;
    setActiveSheet(name);
    setCurrentPage(1);
    const data: any[][] = XLSX.utils.sheet_to_json(workbookRef.Sheets[name], { header: 1 });
    setSheetData(data);
  };

  // Helper to extract video embed source
  const getVideoSource = (videoInput: string) => {
    const raw = videoInput.trim();

    // Check if input is an iframe tag — only allow approved HTTPS embed origins
    if (/^\s*<iframe/i.test(raw)) {
      const approved = extractApprovedEmbedUrl(raw);
      if (approved) {
        return { type: 'iframe', src: approved };
      }
      return { type: 'html5', src: '' };
    }

    // YouTube URLs
    const ytMatch = raw.match(/(?:youtu\.be\/|youtube\.com\/(?:embed\/|v\/|watch\?v=|watch\?.+&v=))([\w-]{11})/i);
    if (ytMatch && ytMatch[1]) {
      return { type: 'iframe', src: `https://www.youtube-nocookie.com/embed/${ytMatch[1]}?rel=0&enablejsapi=1` };
    }

    // Vimeo URLs
    const vimeoMatch = raw.match(/vimeo\.com\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|album\/(\d+)\/video\/|)(\d+)/i);
    if (vimeoMatch && vimeoMatch[3]) {
      return { type: 'iframe', src: `https://player.vimeo.com/video/${vimeoMatch[3]}` };
    }

    // Direct MP4 / WebM / HTML5 video
    return { type: 'html5', src: raw };
  };

  // Filter spreadsheet rows based on table search
  const filteredRows = sheetData.filter((row, idx) => {
    if (idx === 0) return true; // keep header
    if (!tableSearch) return true;
    return row.some((cell) => String(cell ?? '').toLowerCase().includes(tableSearch.toLowerCase()));
  });
  const filteredDataRows = filteredRows.slice(1);
  const pageCount = Math.max(1, Math.ceil(filteredDataRows.length / SPREADSHEET_PAGE_SIZE));
  const visibleRows = filteredDataRows.slice(
    (currentPage - 1) * SPREADSHEET_PAGE_SIZE,
    currentPage * SPREADSHEET_PAGE_SIZE
  );
  const firstVisibleRow = filteredDataRows.length > 0
    ? (currentPage - 1) * SPREADSHEET_PAGE_SIZE + 1
    : 0;
  const lastVisibleRow = Math.min(currentPage * SPREADSHEET_PAGE_SIZE, filteredDataRows.length);

  return (
    <div className={`lms-doc-viewer-wrapper ${fullscreen ? 'is-fullscreen' : ''}`}>
      {/* Top action bar */}
      <div className="viewer-toolbar">
        <div className="viewer-title-group">
          {isVideo && <PlayCircle size={16} className="text-primary" />}
          {isPdf && <FileText size={16} className="text-danger" />}
          {isWord && <FileText size={16} className="text-primary" />}
          {isExcel && <FileSpreadsheet size={16} className="text-success" />}
          {isLinkOrEmbed && <ExternalLink size={16} className="text-info" />}
          <span className="viewer-file-name" title={fileName || title}>
            {fileName || title}
          </span>
          {detectedExt && <span className="viewer-format-pill">{detectedExt.toUpperCase()}</span>}
        </div>

        <div className="viewer-actions">
          {effectiveUrl && (
            <a
              href={effectiveUrl}
              target="_blank"
              rel="noreferrer"
              className="btn btn-secondary btn-sm"
              title="Open or Download file"
            >
              <Download size={13} />
              <span>Download</span>
            </a>
          )}
          <button
            type="button"
            className="btn btn-secondary btn-sm"
            onClick={() => setFullscreen(!fullscreen)}
            title={fullscreen ? 'Exit Fullscreen' : 'View Fullscreen'}
          >
            {fullscreen ? <Minimize2 size={13} /> : <Maximize2 size={13} />}
            <span>{fullscreen ? 'Exit' : 'Fullscreen'}</span>
          </button>
        </div>
      </div>

      {/* Main viewer viewport */}
      <div className="viewer-content-viewport">
        {loading && (
          <div className="viewer-loading-state">
            <RefreshCw size={24} className="spin-icon" />
            <p>Loading document directly in LMS...</p>
          </div>
        )}

        {/* 1. VIDEO VIEWER */}
        {isVideo && effectiveUrl && (
          <div className="video-viewport-container">
            {getVideoSource(effectiveUrl).type === 'iframe' ? (
              <iframe
                src={getVideoSource(effectiveUrl).src}
                title={title}
                className="embedded-video-iframe"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                allowFullScreen
              />
            ) : (
              <video
                controls
                controlsList="nodownload"
                className="embedded-html5-video"
                src={effectiveUrl}
                key={effectiveUrl}
              >
                Your browser does not support the video tag.
              </video>
            )}
          </div>
        )}

        {/* 2. PDF VIEWER */}
        {isPdf && effectiveUrl && (
          <div className="pdf-viewport-container">
            <iframe
              src={`${effectiveUrl}#toolbar=1&navpanes=0`}
              title={fileName || title}
              className="embedded-pdf-iframe"
            />
          </div>
        )}

        {/* 3. WORD DOCUMENT VIEWER (.docx, .doc) */}
        {isWord && effectiveUrl && (
          <div className="word-viewport-container">
            {docHtml ? (
              <div className="word-paper-page">
                <div
                  className="word-doc-body"
                  dangerouslySetInnerHTML={{ __html: docHtml }}
                />
              </div>
            ) : useIframeFallback ? (
              <iframe
                src={`https://docs.google.com/viewer?url=${encodeURIComponent(
                  effectiveUrl.startsWith('/') ? window.location.origin + effectiveUrl : effectiveUrl
                )}&embedded=true`}
                title={fileName || title}
                className="embedded-office-iframe"
              />
            ) : null}
          </div>
        )}

        {/* 4. EXCEL SPREADSHEET VIEWER (.xlsx, .xls, .csv) */}
        {isExcel && effectiveUrl && (
          <div className="excel-viewport-container">
            {/* Sheet Tabs & Search */}
            <div className="excel-sheet-toolbar">
              <div className="excel-sheet-tabs">
                {sheetNames.map((name) => (
                  <button
                    key={name}
                    type="button"
                    className={`sheet-tab-btn ${name === activeSheet ? 'is-active' : ''}`}
                    onClick={() => handleSelectSheet(name)}
                  >
                    <Table size={12} />
                    <span>{name}</span>
                  </button>
                ))}
              </div>

              <div className="excel-search-box">
                <Search size={14} className="search-icon" />
                <input
                  type="text"
                  placeholder="Search spreadsheet data..."
                  value={tableSearch}
                  onChange={(e) => {
                    setTableSearch(e.target.value);
                    setCurrentPage(1);
                  }}
                />
              </div>
            </div>

            {/* Render Tabular Data */}
            {filteredRows.length > 0 ? (
              <div className="excel-table-scrollable">
                <table className="excel-lms-table">
                  <thead>
                    <tr>
                      <th className="row-num-col">#</th>
                      {(filteredRows[0] || []).map((colVal, colIdx) => (
                        <th key={colIdx}>{String(colVal ?? `Col ${colIdx + 1}`)}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {visibleRows.map((row, rIdx) => (
                      <tr key={rIdx}>
                        <td className="row-num-cell">{firstVisibleRow + rIdx}</td>
                        {(filteredRows[0] || []).map((_, cIdx) => (
                          <td key={cIdx}>{row[cIdx] !== undefined && row[cIdx] !== null ? String(row[cIdx]) : ''}</td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
                {filteredDataRows.length > SPREADSHEET_PAGE_SIZE && (
                  <div className="excel-table-pagination">
                    <span>
                      Showing {firstVisibleRow}-{lastVisibleRow} of {filteredDataRows.length} rows
                    </span>
                    <div className="excel-table-pagination-controls">
                      <button
                        type="button"
                        className="btn btn-secondary btn-sm"
                        onClick={() => setCurrentPage((page) => page - 1)}
                        disabled={currentPage === 1}
                      >
                        Previous
                      </button>
                      <span>
                        Page {currentPage} of {pageCount}
                      </span>
                      <button
                        type="button"
                        className="btn btn-secondary btn-sm"
                        onClick={() => setCurrentPage((page) => page + 1)}
                        disabled={currentPage === pageCount}
                      >
                        Next
                      </button>
                    </div>
                  </div>
                )}
              </div>
            ) : useIframeFallback ? (
              <iframe
                src={`https://docs.google.com/viewer?url=${encodeURIComponent(
                  effectiveUrl.startsWith('/') ? window.location.origin + effectiveUrl : effectiveUrl
                )}&embedded=true`}
                title={fileName || title}
                className="embedded-office-iframe"
              />
            ) : !loading ? (
              <div className="viewer-empty-sheet">
                <AlertCircle size={24} />
                <p>No rows found in this sheet.</p>
              </div>
            ) : null}
          </div>
        )}

        {/* 5. LINK OR EMBED RESOURCE */}
        {isLinkOrEmbed && effectiveUrl && (() => {
          const approvedEmbedUrl = extractApprovedEmbedUrl(effectiveUrl);
          const safeExternalUrl = isSafeHttpUrl(effectiveUrl);

          return (
            <div className="link-embed-viewport-container">
              {approvedEmbedUrl ? (
                <iframe
                  src={approvedEmbedUrl}
                  title={title}
                  className="embedded-web-iframe"
                  sandbox="allow-scripts allow-same-origin allow-forms allow-popups"
                  allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                  referrerPolicy="no-referrer"
                />
              ) : (
                <div className="viewer-empty-sheet">
                  <AlertCircle size={24} />
                  <p>
                    Embedded preview is restricted to approved HTTPS providers.
                    {safeExternalUrl ? ' Use the button below to open this resource safely.' : ''}
                  </p>
                </div>
              )}
              <div className="link-card-footer">
                <div>
                  <strong>{title}</strong>
                  {safeExternalUrl && <p className="text-muted">{safeExternalUrl}</p>}
                </div>
                {safeExternalUrl && (
                  <a
                    href={safeExternalUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="btn btn-primary btn-sm"
                  >
                    <ExternalLink size={14} /> Open in New Window
                  </a>
                )}
              </div>
            </div>
          );
        })()}

        {/* Fallback if no URL provided */}
        {!effectiveUrl && !content && (
          <div className="viewer-empty-placeholder">
            <Eye size={36} />
            <p>No file or stream URL attached to this lesson.</p>
          </div>
        )}
      </div>
    </div>
  );
};
