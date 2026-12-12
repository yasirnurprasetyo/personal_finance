import Link from "next/link";
import { FileQuestion } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";

export default function NotFound() {
  return (
    <main className="flex min-h-screen items-center justify-center bg-background px-6 py-16">
      <Card className="w-full max-w-md text-center">
        <CardHeader className="items-center">
          <div className="mb-2 rounded-full bg-muted p-3 text-muted-foreground">
            <FileQuestion className="h-6 w-6" />
          </div>
          <CardTitle className="text-section-title">
            Halaman Tidak Ditemukan
          </CardTitle>
          <CardDescription>
            Rute yang Anda tuju tidak tersedia atau telah dipindahkan.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <p className="font-mono text-xs text-muted-foreground">404</p>
        </CardContent>
        <CardFooter className="justify-center">
          <Button asChild>
            <Link href="/dashboard">Kembali ke Dashboard</Link>
          </Button>
        </CardFooter>
      </Card>
    </main>
  );
}
