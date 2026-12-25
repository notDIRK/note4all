// Collects policy violations of the page (the check expects none).
window.CSPV = [];
document.addEventListener('securitypolicyviolation', e => window.CSPV.push(e.violatedDirective + ' ' + (e.blockedURI || '') + ' ' + (e.sample || '').slice(0, 60) + ' @' + (e.sourceFile || '').split('/').pop() + ':' + e.lineNumber + ':' + e.columnNumber));
