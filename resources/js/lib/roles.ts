/**
 * Turn a role from config/access.php into a label: "team-lead" becomes "Team lead".
 */
export function roleLabel(role: string): string {
    const words = role.replaceAll(/[-_]/g, ' ');

    return words.charAt(0).toUpperCase() + words.slice(1);
}
