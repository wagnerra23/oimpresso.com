"use client";

// Divisa que arrasta entre dois painéis. API da react-resizable-panels v4 (Group/Panel/Separator):
// tamanho em número é PIXEL; porcentagem vai como texto ("45%").

import { GripVertical } from "lucide-react";
import * as ResizablePrimitive from "react-resizable-panels";
import * as React from "react";

import { cn } from "@/Lib/utils";

const ResizablePanelGroup = ({
  className,
  ...props
}: React.ComponentProps<typeof ResizablePrimitive.Group>) => (
  <ResizablePrimitive.Group className={cn("h-full w-full", className)} {...props} />
);

const ResizablePanel = ResizablePrimitive.Panel;

const ResizableHandle = ({
  withHandle,
  className,
  ...props
}: React.ComponentProps<typeof ResizablePrimitive.Separator> & {
  withHandle?: boolean;
}) => (
  <ResizablePrimitive.Separator
    className={cn(
      "relative flex w-1 items-center justify-center bg-border transition-colors hover:bg-primary focus-visible:bg-primary focus-visible:outline-none",
      className,
    )}
    {...props}
  >
    {withHandle && (
      <div className="z-10 flex h-6 w-3 items-center justify-center rounded-sm border bg-border">
        <GripVertical className="h-3 w-2.5" />
      </div>
    )}
  </ResizablePrimitive.Separator>
);

export { ResizablePanelGroup, ResizablePanel, ResizableHandle };
