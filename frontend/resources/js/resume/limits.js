// What a file may cost. A resume has a page or two, and a few hundred kilobytes.
export const LARGEST = 10 * 1024 * 1024; // bytes, as it is
export const UNPACKED = 20 * 1024 * 1024; // bytes, what comes out of a zip
export const PAGES = 12;
export const ENTRIES = 30; // of each kind, and
export const SKILLS = 100; // what a profile holds (EntryRules)
export const LINES = 4000;
export const LINE = 1500; // letters
export const PIECE = 32 * 1024 * 1024; // bytes: the most any one part of a PDF may unpack to
export const LOADING = 60; // seconds, until the reader itself has arrived
export const SECONDS = 10; // for the file, from then on
