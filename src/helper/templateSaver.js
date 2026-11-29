// The inline Social Share editor registers its save here; the main window's Save calls it when the author changed something.
const templateSaver = {
    save: null,
    isDirty: () => false,
};

export default templateSaver;
