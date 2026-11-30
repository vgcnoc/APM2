export function paginateAttendanceRanking(employees, page, pageSize = 10) {
    const totalPages = Math.max(1, Math.ceil(employees.length / pageSize));
    const currentPage = Math.min(Math.max(1, Number(page) || 1), totalPages);
    const offset = (currentPage - 1) * pageSize;
    return { items: employees.slice(offset, offset + pageSize), totalPages, offset };
}
